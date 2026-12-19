import { useEffect, useRef, useState } from "react";
import { Document, Page, pdfjs } from "react-pdf";
import type { PageCallback } from "react-pdf/dist/esm/shared/types.js";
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

/**
 * One page at a time with Prev/Next, not a continuous scroll — matches
 * this app's single-screen-at-a-time mobile shell (see
 * PROJECT_STARTING_POINT.md) better than a long scrollable document would
 * on a phone-width viewport.
 *
 * Fullscreen is a single <Document>/<Page> pair that's always mounted —
 * tapping the slide just restyles its own wrapper (position: fixed,
 * covering the viewport) instead of creating a second, separate <Page>
 * for the fullscreen view. An earlier version did that (one inline, one
 * in a portal) and it was unreliable: react-pdf's <Page> throws if it
 * ever renders before its own internal page/context state is ready, and
 * mounting a second instance just to show the same page a second way
 * doubled the ways that could go wrong. A single instance that's only
 * ever restyled can't hit that at all.
 */
export default function SlideViewer({ fileUrl }: Props) {
  const [numPages, setNumPages] = useState<number | null>(null);
  const [pageNumber, setPageNumber] = useState(1);
  const [loadError, setLoadError] = useState(false);
  const [isFullscreen, setIsFullscreen] = useState(false);

  // This component doesn't get a fresh instance (and fresh state) just
  // because the student opened a different slide deck — StudyLibrary
  // re-uses the same element position, so without this a deck with
  // fewer pages than whatever page the previous one was left on would
  // try to render a page number past its own last page.
  useEffect(() => {
    setNumPages(null);
    setPageNumber(1);
    setLoadError(false);
    setIsFullscreen(false);
  }, [fileUrl]);

  // A hardcoded width (340 previously) rendered noticeably smaller than
  // the actual card on most phones — the slide looked like a short
  // square instead of filling the space it had. Measuring the real
  // container's width and re-rendering at that size instead makes it
  // fill whatever room it actually has — the card normally, or the
  // whole screen once fullscreen's CSS takes over this same element.
  const containerRef = useRef<HTMLDivElement>(null);
  const [pageWidth, setPageWidth] = useState(340);

  useEffect(() => {
    const el = containerRef.current;
    if (!el) return;

    const observer = new ResizeObserver(([entry]) => {
      if (entry) setPageWidth(entry.contentRect.width);
    });
    observer.observe(el);
    return () => observer.disconnect();
  }, []);

  // Fullscreen has real vertical room to work with (unlike the card),
  // so a landscape deck should be scaled by whichever of its available
  // width or height lets it fill more of the screen — not always
  // capped to the screen's width, which is "correct" but looks like the
  // same short rectangle the card had before. Needs the scrollable
  // area's actual height and the PDF page's own aspect ratio to work
  // out which bound is the tighter one.
  const scrollAreaRef = useRef<HTMLDivElement>(null);
  const [scrollAreaHeight, setScrollAreaHeight] = useState(0);
  const [pageAspect, setPageAspect] = useState<number | null>(null);

  useEffect(() => {
    if (!isFullscreen) return;
    const el = scrollAreaRef.current;
    if (!el) return;

    const observer = new ResizeObserver(([entry]) => {
      if (entry) setScrollAreaHeight(entry.contentRect.height);
    });
    observer.observe(el);
    return () => observer.disconnect();
  }, [isFullscreen]);

  function handlePageLoad(page: PageCallback) {
    setPageAspect(page.originalWidth / page.originalHeight);
  }

  const fullscreenWidth =
    isFullscreen && pageAspect && scrollAreaHeight > 0
      ? Math.min(pageWidth, scrollAreaHeight * pageAspect)
      : pageWidth;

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

  const buttonColor = isFullscreen
    ? "text-white disabled:text-gray-500"
    : "text-brand-600 disabled:text-gray-300";
  const labelColor = isFullscreen ? "text-gray-300" : "text-gray-400";

  return (
    <div
      className={
        isFullscreen
          ? "fixed inset-0 z-[60] flex flex-col bg-black"
          : undefined
      }
    >
      {isFullscreen && (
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
      )}

      <div
        ref={scrollAreaRef}
        className={
          isFullscreen
            ? "flex min-h-0 flex-1 items-center overflow-y-auto"
            : undefined
        }
      >
        <div ref={containerRef} className={isFullscreen ? "w-full" : undefined}>
          <Document
            file={fileUrl}
            onLoadSuccess={({ numPages }) => setNumPages(numPages)}
            onLoadError={() => setLoadError(true)}
            loading={
              <p className="py-10 text-center text-sm text-gray-400">
                Loading slides…
              </p>
            }
          >
            <button
              type="button"
              onClick={() => {
                if (!isFullscreen) setIsFullscreen(true);
              }}
              aria-label="View fullscreen"
              className="relative mx-auto block"
            >
              <Page
                pageNumber={pageNumber}
                width={fullscreenWidth}
                onLoadSuccess={handlePageLoad}
                className="overflow-hidden rounded-xl"
              />
              {!isFullscreen && (
                <span className="absolute right-2 bottom-2 flex h-8 w-8 items-center justify-center rounded-full bg-black/50 text-white">
                  <ExpandIcon className="h-4 w-4" />
                </span>
              )}
            </button>
          </Document>
        </div>
      </div>

      {numPages && (
        <div
          className={`flex items-center justify-between ${
            isFullscreen
              ? "px-4 pt-3 pb-[max(1rem,env(safe-area-inset-bottom))]"
              : "mt-3"
          }`}
        >
          <button
            type="button"
            onClick={goPrev}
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
            onClick={goNext}
            disabled={pageNumber >= numPages}
            className={`rounded-lg px-3 py-1.5 text-sm font-medium ${buttonColor}`}
          >
            Next
          </button>
        </div>
      )}
    </div>
  );
}
