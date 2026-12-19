import { Component, type ReactNode } from "react";

type Props = { children: ReactNode };
type State = { hasError: boolean };

/**
 * A crash anywhere below this used to take the whole app down to a
 * blank white screen, since nothing caught it — render errors unwind
 * all the way to React's root with no boundary in between. The most
 * common real cause isn't a code bug: it's a lazy-loaded chunk (like
 * SlideViewer's) whose hashed filename no longer exists on the server
 * because a newer deploy replaced it, while this tab's already-loaded
 * main bundle (or the PWA's cached copy of it) is still the old one.
 * Reloading always recovers from that — it re-fetches the current
 * index.html and the real, current chunk names that go with it.
 */
export default class ErrorBoundary extends Component<Props, State> {
  state: State = { hasError: false };

  static getDerivedStateFromError() {
    return { hasError: true };
  }

  componentDidCatch(error: unknown) {
    console.error("Uncaught render error:", error);
  }

  render() {
    if (this.state.hasError) {
      return (
        <div className="flex min-h-screen flex-col items-center justify-center gap-4 bg-gray-50 px-6 text-center">
          <p className="text-base font-semibold text-gray-800">
            Something went wrong
          </p>
          <p className="max-w-xs text-sm text-gray-500">
            A new version of the app may have been published since this
            page loaded. Reloading usually fixes this.
          </p>
          <button
            type="button"
            onClick={() => window.location.reload()}
            className="rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white"
          >
            Reload
          </button>
        </div>
      );
    }

    return this.props.children;
  }
}
