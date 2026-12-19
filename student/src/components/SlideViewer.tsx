import { useEffect, useRef, useState } from "react";
import { createPortal } from "react-dom";
import { Document, Page, pdfjs } from "react-pdf";
import type { PDFDocumentProxy } from "pdfjs-dist";
import "react-pdf/dist/Page/AnnotationLayer.css";
import "react-pdf/dist/Page/TextLayer.css";
import { ChevronLeftIcon, ExpandIcon } from "./icons";

// pdf.js does its actual parsing/rendering work off the main thread, in a
// worker script it loads by URL — this points it at the copy react-pdf's
// own dependency (pdfjs-dist) ships, built via Vite's `?url` convention so
// the worker file is included in the production bundle rather than
// expected to exist at some CDN URL at runtime.
pdfjs.GlobalWorkerOptions.workerSrc = new URL(
  "pdfjs-dist/build/pdf.worker.min.mjs",
  import.meta.url,
).toString();

type Props = {
  fileUrl: string;
};

/** Measures an element's own width via ResizeObserver — same trick for
 * both the inline card and the fullscreen overlay, just pointed at
 * whichever container is on screen at the time. */
function useMeasuredWidth(active: boolean, fallback: number) {
  const ref = useRef<HTMLDivElement>(null);
  const [width, setWidth] = useState(fallback);

  useEffect(() => {
    if (!active) return;
    const el = ref.current;
    if (!el) return;

    const observer = new ResizeObserver(([entry]) => {
      if (entry) setWidth(entry.contentRect.width);
    });
    observer.observe(el);
    return () => observer.disconnect();
  }, [active]);

  return [ref, width] as const;
}

/** Prev / Next + "Page X of Y" — shared between the inline card and the
 * fullscreen overlay so the two never drift out of sync with each other. */
function PageControls({
  pageNumber,
  numPages,
  onPrev,
  onNext,
  variant = "light",
  className = "",
}: {
  pageNumber: number;
  numPages: number;
  onPrev: () => void;
  onNext: () => void;
  variant?: "light" | "dark";
  className?: string;
}) {
  const buttonColor =
    variant === "dark"
      ? "text-white disabled:text-gray-500"
      : "text-brand-600 disabled:text-gray-300";
  const labelColor = variant === "dark" ? "text-gray-300" : "text-gray-400";

  return (
    <div className={`flex items-center justify-between ${className}`}>
      <button
        type="button"
        onClick={onPrev}
        disabled={pageNumber <= 1}
        className={`flex items-center gap-1 rounded-lg px-3 py-1.5 text-sm font-medium ${buttonColor}`}
      >
        <ChevronLeftIcon className="h-4 w-4" />
        Prev
      </button>
      <span className={`text-xs ${labelColor}`}>
        Page {pageNumber} of {numPages}
      </span>
      <button
        type="button"
        onClick={onNext}
        disabled={pageNumber >= numPages}
        className={`rounded-lg px-3 py-1.5 text-sm font-medium ${buttonColor}`}
      >
        Next
      </button>
    </div>
  );
}

/**
 * One page at a time with Prev/Next, not a continuous scroll — matches
 * this app's single-screen-at-a-time mobile shell (see
 * PROJECT_STARTING_POINT.md) better than a long scrollable document would
 * on a phone-width viewport.
 */
export default function SlideViewer({ fileUrl }: Props) {
  const [numPages, setNumPages] = useState<number | null>(null);
  const [pdfProxy, setPdfProxy] = useState<PDFDocumentProxy | null>(null);
  const [pageNumber, setPageNumber] = useState(1);
  const [loadError, setLoadError] = useState(false);
  const [fullscreenError, setFullscreenError] = useState(false);
  const [isFullscreen, setIsFullscreen] = useState(false);

  // This component doesn't get a fresh instance (and fresh state) just
  // because the student opened a different slide deck — StudyLibrary
  // re-uses the same element position, so without this a deck with
  // fewer pages than whatever page the previous one was left on would
  // try to render a page number past its own last page.
  useEffect(() => {
    setNumPages(null);
    setPdfProxy(null);
    setPageNumber(1);
    setLoadError(false);
    setFullscreenError(false);
    setIsFullscreen(false);
  }, [fileUrl]);

  // A hardcoded width (340 previously) rendered noticeably smaller than
  // the actual card on most phones — the slide looked like a short
  // square instead of filling the space it had. Measuring the real
  // container width and re-rendering at that size instead makes it fill
  // whatever room its caller's card actually gives it, same as any other
  // responsive image. The fullscreen overlay uses the exact same trick,
  // just measuring its own (much larger) container instead.
  const [containerRef, pageWidth] = useMeasuredWidth(!isFullscreen, 340);
  const [fullscreenRef, fullscreenWidth] = useMeasuredWidth(
    isFullscreen,
    340,
  );

  // Background content shouldn't scroll behind a fullscreen overlay —
  // restored on close/unmount so leaving fullscreen never leaves the
  // rest of the app stuck unscrollable.
  useEffect(() => {
    if (!isFullscreen) return;
    const previousOverflow = document.body.style.overflow;
    document.body.style.overflow = "hidden";
    return () => {
      document.body.style.overflow = previousOverflow;
    };
  }, [isFullscreen]);

  useEffect(() => {
    if (!isFullscreen) return;
    function handleKeyDown(e: KeyboardEvent) {
      if (e.key === "Escape") setIsFullscreen(false);
    }
    window.addEventListener("keydown", handleKeyDown);
    return () => window.removeEventListener("keydown", handleKeyDown);
  }, [isFullscreen]);

  // No outer card chrome (border/shadow/padding) — every caller renders
  // this inside its own already-styled container, matching the sibling
  // branches (body text, url link) this replaces at the same call site.
  if (loadError) {
    return (
      <div className="text-center">
        <p className="text-sm text-gray-400">
          Couldn't load this slide deck.
        </p>
        <a
          href={fileUrl}
          target="_blank"
          rel="noopener noreferrer"
          className="mt-2 inline-block text-sm font-medium text-brand-600 underline"
        >
          Open the PDF directly
        </a>
      </div>
    );
  }

  function goPrev() {
    setPageNumber((p) => Math.max(1, p - 1));
  }
  function goNext() {
    if (numPages) setPageNumber((p) => Math.min(numPages, p + 1));
  }

  return (
    <div ref={containerRef}>
      <Document
        file={fileUrl}
        onLoadSuccess={(pdf) => {
          setNumPages(pdf.numPages);
          setPdfProxy(pdf);
        }}
        onLoadError={() => setLoadError(true)}
        loading={
          <p className="py-10 text-center text-sm text-gray-400">
            Loading slides…
          </p>
        }
      >
        {/* Only one live render of this page at a time — while the
            fullscreen overlay below is open, it (not this one) owns the
            on-screen render of the same underlying pdf object. Gated on
            pdfProxy (not just being a child of <Document>) and passing
            it explicitly — <Document> can commit its children one
            render before this component's own onLoadSuccess callback
            (which sets pdfProxy) actually runs, and <Page> throws if it
            ever renders with no pdf available yet. */}
        {!isFullscreen && pdfProxy && (
          <button
            type="button"
            onClick={() => setIsFullscreen(true)}
            aria-label="View fullscreen"
            className="relative mx-auto block"
          >
            <Page
              pdf={pdfProxy}
              pageNumber={pageNumber}
              width={pageWidth}
              className="overflow-hidden rounded-xl"
            />
            <span className="absolute right-2 bottom-2 flex h-8 w-8 items-center justify-center rounded-full bg-black/50 text-white">
              <ExpandIcon className="h-4 w-4" />
            </span>
          </button>
        )}
      </Document>

      {numPages && (
        <PageControls
          pageNumber={pageNumber}
          numPages={numPages}
          onPrev={goPrev}
          onNext={goNext}
          className="mt-3"
        />
      )}

      {isFullscreen &&
        numPages &&
        pdfProxy &&
        createPortal(
          <div className="fixed inset-0 z-[60] flex flex-col bg-black">
            <div className="flex items-center gap-3 px-4 pt-[max(1rem,env(safe-area-inset-top))] pb-3">
              <button
                type="button"
                onClick={() => setIsFullscreen(false)}
                className="flex items-center gap-1 text-sm font-medium text-white"
              >
                <ChevronLeftIcon className="h-5 w-5" />
                Back
              </button>
            </div>

            <div
              ref={fullscreenRef}
              className="min-h-0 flex-1 overflow-y-auto"
            >
              {fullscreenError ? (
                <p className="py-10 text-center text-sm text-gray-400">
                  Couldn't load this slide deck.
                </p>
              ) : (
                // Reuses the pdf object already loaded for the inline
                // card (via the `pdf` prop) instead of fetching and
                // parsing the same file a second time.
                <Page
                  pdf={pdfProxy}
                  pageNumber={pageNumber}
                  width={fullscreenWidth}
                  onLoadError={() => setFullscreenError(true)}
                  className="mx-auto overflow-hidden"
                />
              )}
            </div>

            <PageControls
              pageNumber={pageNumber}
              numPages={numPages}
              onPrev={goPrev}
              onNext={goNext}
              variant="dark"
              className="px-4 pt-3 pb-[max(1rem,env(safe-area-inset-bottom))]"
            />
          </div>,
          document.body,
        )}
    </div>
  );
}
