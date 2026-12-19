import { useState } from "react";
import type { FormEvent } from "react";
import { Modal } from "../../components/ui/modal";
import Label from "../../components/form/Label";
import Input from "../../components/form/InputField";
import Button from "../../components/ui/button/Button";
import { createSubject, updateSubject } from "../../lib/studyLibrary";
import { ApiError } from "../../types/common";
import type { Track } from "../../types/common";
import type { AcademicYear, Semester, Subject } from "../../types/studyLibrary";

const YEAR_OPTIONS: { value: AcademicYear; label: string }[] = [
  { value: 1, label: "First Year" },
  { value: 2, label: "Second Year" },
  { value: 3, label: "Third Year" },
  { value: 4, label: "Fourth Year" },
];

// Mirrors Track::allowedYears() on the backend (api/app/Domain/Shared/Enums/Track.php)
// — Emergency Nursing only runs for Year 3/4 students, unlike Nursing/Midwifery
// which cover all four years.
const ALLOWED_YEARS: Record<Track, AcademicYear[]> = {
  nursing: [1, 2, 3, 4],
  midwifery: [1, 2, 3, 4],
  emergency_nursing: [3, 4],
};

const SEMESTER_OPTIONS: { value: Semester; label: string }[] = [
  { value: 1, label: "First Semester" },
  { value: 2, label: "Second Semester" },
];

type Props = {
  /** Editing an existing subject, or creating a new one. */
  subject: Subject | null;
  /** Only used in create mode — pre-fills from the folder the admin has open, still editable. */
  defaultYear?: AcademicYear;
  defaultSemester?: Semester;
  onClose: () => void;
  onSaved: (subject: Subject) => void;
};

export default function SubjectFormModal({
  subject,
  defaultYear,
  defaultSemester,
  onClose,
  onSaved,
}: Props) {
  const isEdit = subject !== null;

  const [name, setName] = useState(subject?.name ?? "");
  const [track, setTrack] = useState<Track>(subject?.track ?? "nursing");
  const [year, setYear] = useState<AcademicYear>(
    subject?.year ?? defaultYear ?? 1,
  );
  const [semester, setSemester] = useState<Semester>(
    subject?.semester ?? defaultSemester ?? 1,
  );
  const [submitting, setSubmitting] = useState(false);
  const [formError, setFormError] = useState<string | null>(null);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string[]>>(
    {},
  );

  const yearOptions = YEAR_OPTIONS.filter((opt) =>
    ALLOWED_YEARS[track].includes(opt.value),
  );

  function handleTrackChange(nextTrack: Track) {
    setTrack(nextTrack);
    if (!ALLOWED_YEARS[nextTrack].includes(year)) {
      setYear(ALLOWED_YEARS[nextTrack][0]);
    }
  }

  async function handleSubmit(e: FormEvent) {
    e.preventDefault();
    setFormError(null);
    setFieldErrors({});
    setSubmitting(true);
    try {
      const res = isEdit
        ? await updateSubject(subject.id, { name, track, year, semester })
        : await createSubject({ name, track, year, semester });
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
        <h3 className="mb-5 text-lg font-semibold text-gray-800 dark:text-white/90">
          {isEdit ? "Edit subject" : "New subject"}
        </h3>

        {formError && (
          <div className="mb-4 rounded-lg bg-error-50 px-4 py-2.5 text-sm text-error-600 dark:bg-error-500/10 dark:text-error-400">
            {formError}
          </div>
        )}

        <div className="flex flex-col gap-4">
          <div>
            <Label htmlFor="subject_name">Name</Label>
            <Input
              id="subject_name"
              value={name}
              onChange={(e) => setName(e.target.value)}
              placeholder="e.g. Fundamentals of Nursing"
              error={Boolean(fieldErrors.name?.[0])}
              hint={fieldErrors.name?.[0]}
            />
          </div>

          <div>
            <Label htmlFor="subject_track">Track</Label>
            <select
              id="subject_track"
              value={track}
              onChange={(e) => handleTrackChange(e.target.value as Track)}
              className="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 focus:border-brand-300 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 dark:border-gray-700 dark:text-white/90"
            >
              <option value="nursing">Nursing</option>
              <option value="midwifery">Midwifery</option>
              <option value="emergency_nursing">Emergency Nursing</option>
            </select>
          </div>

          <div className="grid grid-cols-2 gap-4">
            <div>
              <Label htmlFor="subject_year">Year</Label>
              <select
                id="subject_year"
                value={year}
                onChange={(e) => setYear(Number(e.target.value) as AcademicYear)}
                className="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 focus:border-brand-300 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 dark:border-gray-700 dark:text-white/90"
              >
                {yearOptions.map((opt) => (
                  <option key={opt.value} value={opt.value}>
                    {opt.label}
                  </option>
                ))}
              </select>
              {track === "emergency_nursing" && (
                <p className="mt-1 text-xs text-gray-400">
                  Emergency Nursing only runs for Year 3/4.
                </p>
              )}
            </div>

            <div>
              <Label htmlFor="subject_semester">Semester</Label>
              <select
                id="subject_semester"
                value={semester}
                onChange={(e) => setSemester(Number(e.target.value) as Semester)}
                className="h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 text-sm text-gray-800 focus:border-brand-300 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 dark:border-gray-700 dark:text-white/90"
              >
                {SEMESTER_OPTIONS.map((opt) => (
                  <option key={opt.value} value={opt.value}>
                    {opt.label}
                  </option>
                ))}
              </select>
            </div>
          </div>
        </div>

        <div className="mt-6 flex justify-end gap-3">
          <Button type="button" variant="outline" onClick={onClose}>
            Cancel
          </Button>
          <Button type="submit" disabled={submitting}>
            {submitting ? "Saving…" : isEdit ? "Save changes" : "Create"}
          </Button>
        </div>
      </form>
    </Modal>
  );
}
