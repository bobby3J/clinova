import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import { registerSW } from "virtual:pwa-register";
import "./index.css";
import App from "./App.tsx";

// vite-plugin-pwa's auto-injected registration only checks for a new
// service worker on a fresh navigation to the page — fine for a browser
// tab, but an installed/standalone PWA is typically just resumed from
// the background, not reloaded, so it can sit on a stale version for up
// to the browser's own 24h SW-update-check interval. Registering here
// instead lets us force a check (registration.update()) whenever the
// app is actually brought back to the foreground, so students on their
// phones see new deploys without having to fully close and reopen.
const updateSW = registerSW({ immediate: true });

document.addEventListener("visibilitychange", () => {
  if (document.visibilityState === "visible") {
    updateSW();
  }
});

createRoot(document.getElementById("root")!).render(
  <StrictMode>
    <App />
  </StrictMode>,
);
