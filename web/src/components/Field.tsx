import { useId, type InputHTMLAttributes, type ReactNode } from 'react';

interface FieldProps extends InputHTMLAttributes<HTMLInputElement> {
  label: ReactNode;
  error?: string;
}

/** Champ de formulaire étiqueté ; l'erreur est reliée au champ (aria-describedby). */
export function Field({ label, error, ...input }: FieldProps) {
  const errorId = useId();
  return (
    <label className="field">
      <span>{label}</span>
      <input
        className="input"
        aria-invalid={error ? true : undefined}
        aria-describedby={error ? errorId : undefined}
        {...input}
      />
      {error && (
        <span id={errorId} className="form-err">
          {error}
        </span>
      )}
    </label>
  );
}
