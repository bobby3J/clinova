import { createContext, useContext, useState, type ReactNode } from "react";

/**
 * Carries the in-progress focus session across the three-screen flow
 * (setup -> active -> break) without threading it through URL params or
 * route state — simpler for a strictly linear flow, same
 * context-for-shared-UI-state convention AuthContext already uses.
 *
 * Persisted to localStorage (see STORAGE_KEY below) so the session survives
 * a reload — including the kind a mobile browser/PWA does on its own after
 * backgrounding the tab for a while. Without this, that reload wiped the
 * in-memory session and ActiveSession immediately bounced the student back
 * to setup, which reads as "the session just ended" even though nothing
 * about the timer itself was supposed to stop. Elapsed time is always
 * computed from startedAt (a real wall-clock timestamp, see ActiveSession),
 * so a session restored after being away picks up exactly where it would
 * have been — including already being finished, if enough time passed.
 */
type InProgressSession = {
  sessionId: number;
  plannedMinutes: number;
  soundId: number | null;
  soundName: string | null;
  soundUrl: string | null;
  startedAt: string;
};

type StudySessionContextType = {
  session: InProgressSession | null;
  setSession: (session: InProgressSession | null) => void;
};

const StudySessionContext = createContext<StudySessionContextType | undefined>(
  undefined,
);

const STORAGE_KEY = "clinova:study-with-me:active-session";

function readPersistedSession(): InProgressSession | null {
  try {
    const raw = localStorage.getItem(STORAGE_KEY);
    return raw ? (JSON.parse(raw) as InProgressSession) : null;
  } catch {
    return null;
  }
}

function persistSession(session: InProgressSession | null) {
  try {
    if (session) {
      localStorage.setItem(STORAGE_KEY, JSON.stringify(session));
    } else {
      localStorage.removeItem(STORAGE_KEY);
    }
  } catch {
    // Storage unavailable (private browsing, quota, etc.) — the session
    // still works for this tab's lifetime via in-memory state, it just
    // won't survive a reload. Not worth surfacing to the student.
  }
}

export function StudySessionProvider({ children }: { children: ReactNode }) {
  const [session, setSessionState] = useState<InProgressSession | null>(
    readPersistedSession,
  );

  function setSession(next: InProgressSession | null) {
    persistSession(next);
    setSessionState(next);
  }

  return (
    <StudySessionContext.Provider value={{ session, setSession }}>
      {children}
    </StudySessionContext.Provider>
  );
}

export const useStudySession = () => {
  const context = useContext(StudySessionContext);
  if (context === undefined) {
    throw new Error(
      "useStudySession must be used within a StudySessionProvider",
    );
  }
  return context;
};

export type { InProgressSession };
