import { useTranslation } from 'react-i18next';
import type { SetStatus } from '../../api/types';

type StepState = 'pending' | 'current' | 'done' | 'error';

const STEPS = ['queued', 'syncing', 'ready'] as const;

const STEP_STATES: Record<SetStatus, readonly [StepState, StepState, StepState]> = {
  listed: ['pending', 'pending', 'pending'],
  queued: ['current', 'pending', 'pending'],
  syncing: ['done', 'current', 'pending'],
  ready: ['done', 'done', 'done'],
  failed: ['done', 'error', 'pending'],
};

interface SetProgressProps {
  status: SetStatus;
  /** `compact` (default) shows the steps only while a set is being prepared; `full` always shows them, with labels. */
  variant?: 'compact' | 'full';
}

const MARK: Record<StepState, string> = { pending: '', current: '', done: '✓', error: '!' };

/** Status text of a set plus its three preparation steps (queued, syncing, ready); the text stays the accessible source. */
export function SetProgress({ status, variant = 'compact' }: SetProgressProps) {
  const { t } = useTranslation();
  const states = STEP_STATES[status];
  const showSteps = variant === 'full' || status === 'queued' || status === 'syncing' || status === 'failed';
  return (
    <span className={`set-progress set-progress--${variant}`}>
      <span className={`badge set-status set-status--${status}`}>{t(`catalog.status.${status}`, { defaultValue: status })}</span>
      {showSteps && (
        <ol className="set-progress__steps" aria-hidden="true">
          {STEPS.map((step, index) => (
            <li key={step} className={`set-progress__step set-progress__step--${states[index]}`} data-state={states[index]}>
              <span className="set-progress__mark">{MARK[states[index]]}</span>
              {variant === 'full' && <span className="set-progress__label">{t(`catalog.step.${step}`)}</span>}
              {states[index] === 'current' && <span className="set-progress__bar" />}
            </li>
          ))}
        </ol>
      )}
    </span>
  );
}
