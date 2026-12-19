import { useState } from "react";
import type { FormEvent } from "react";
import { Modal } from "../../components/ui/modal";
import Label from "../../components/form/Label";
import Button from "../../components/ui/button/Button";
import { updateUserTrack } from "../../lib/users";
import { ApiError, type Track } from "../../types/common";
import type { AdminUser } from "../../types/users";

// Mirrors Track::allowedLevels() on the backend
// (api/app/Domain/Shared/Enums/Track.php) — Emergency Nursing only runs
// for Level 300/400 students, unlike Nursing/Midwifery which cover all
// four.
const ALLOWED_LEVELS: Record<Track, string[]> = {
  nursing: ["100", "200", "300", "400"],
  midwifery: ["100", "200", "300", "400"],
  emergency_nursing: ["300", "400"],
};

const TRACK_LABEL: Record<Track, string> = {
  nursing: "Nursing",
  midwifery: "Midwifery",
  emergency_nursing: "Emergency Nursing",
};

type Props = {
  user: AdminUser;
  onClose: () => void;
  onSaved: (user: AdminUser) => void;
};

export default function UserTrackFormModal({ user, onClose, onSaved }: Props) {
  const [track, setTrack] = useState<Track | "">(user.track ?? "");
  const [level, setLevel] = useState<string>(user.level ?? "");
  const [submitting, setSubmitting] = useState(false);
  const [formError, setFormError] = useState<string | null>(null);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string[]>>({});

  const levelOptions = track ? ALLOWED_LEVELS[track] : [];

  function handleTrackChange(next: Track | "") {
    setTrack(next);
    if (next && !ALLOWED_LEVELS[next].includes(level)) {
      setLevel("");
    }
  }

  async function handleSubmit(e: FormEvent) {
    e.preventDefault();
    setFormError(null);
    setFieldErrors({});
    setSubmitting(true);
    try {
      const res = await updateUserTrack(user.id, {
        track: track || null,
        level: level || null,
      });
      onSaved(res.data);
    } catch (err) {
      if (err instanceof ApiError && err.status === 422 && err.errors) {
        setFieldErrors(err.errors);
      } else if (err instanceof ApiError) {
        setFormError(err.message);
      } else {
        setFormError("Something went wrong. Try again.");
      }
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <Modal isOpen onClose={onClose} className="max-w-md">
      <form
        onSubmit={handleSubmit}
        className="rounded-3xl bg-white p-6 dark:bg-gray-dark"
      >
        <h3 className="mb-1 text-lg font-semibold text-gray-800 dark:text-white/90">
          Set track &amp; level
        </h3>
        <p className="mb-5 text-sm text-gray-500 dark:text-gray-400">
          {user.name}
        </p>

        {formError && (
          <div className="mb-4 rounded-lg bg-error-50 px-4 py-2.5 text-sm text-error-600 dark:bg-error-500/10 dark:text-error-400">
            {formError}
          </div>
        )}

        <div className="flex flex-col gap-4">
          <div>
            <Label htmlFor="user_track">Track</Label>
            <select
              id="user_track"
              value={track}
              onChange={(e) => handleTrackChange(e.target.value as Track | "")}
              className="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 focus:border-brand-300 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 dark:border-gray-700 dark:text-white/90"
            >
              <option value="">No track assigned</option>
              <option value="nursing">{TRACK_LABEL.nursing}</option>
              <option value="midwifery">{TRACK_LABEL.midwifery}</option>
              <option value="emergency_nursing">
                {TRACK_LABEL.emergency_nursing}
              </option>
            </select>
            {fieldErrors.track?.[0] && (
              <p className="mt-1 text-xs text-error-500">{fieldErrors.track[0]}</p>
            )}
          </div>

          <div>
            <Label htmlFor="user_level">Level</Label>
            <select
              id="user_level"
              value={level}
              disabled={!track}
              onChange={(e) => setLevel(e.target.value)}
              className="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 focus:border-brand-300 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 disabled:cursor-not-allowed disabled:opacity-50 dark:border-gray-700 dark:text-white/90"
            >
              <option value="">No level set</option>
              {levelOptions.map((lvl) => (
                <option key={lvl} value={lvl}>
                  Level {lvl}
                </option>
              ))}
            </select>
            {fieldErrors.level?.[0] && (
              <p className="mt-1 text-xs text-error-500">{fieldErrors.level[0]}</p>
            )}
            {track === "emergency_nursing" && (
              <p className="mt-1 text-xs text-gray-400">
                Emergency Nursing only runs for Level 300/400.
              </p>
            )}
          </div>
        </div>

        <div className="mt-6 flex justify-end gap-3">
          <Button type="button" variant="outline" onClick={onClose}>
            Cancel
          </Button>
          <Button type="submit" disabled={submitting}>
            {submitting ? "Saving…" : "Save"}
          </Button>
        </div>
      </form>
    </Modal>
  );
}
