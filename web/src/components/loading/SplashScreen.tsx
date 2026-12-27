import { useTranslation } from 'react-i18next';
import { useDelayedFlag } from './useDelayedFlag';
import { Logo } from '../Logo';

interface SplashScreenProps {
  /** Screen-reader label; defaults to « Chargement… ». */
  label?: string;
}

/** Startup screen: the brand word over three card backs flipping in turn. */
export function SplashScreen({ label }: SplashScreenProps) {
  const { t } = useTranslation();
  const visible = useDelayedFlag(true);
  return (
    <div className="splash" role="status">
      <span className="sr-only">{label ?? t('app.loading')}</span>
      {visible && (
        <div className="splash__stage" aria-hidden="true">
          <div className="splash__cards">
            {[0, 1, 2].map((index) => (
              <span key={index} className={`splash__card splash__card--${index}`}>
                <span className="splash__flip">
                  <span className="splash__face splash__face--back" />
                  <span className="splash__face splash__face--front" />
                </span>
              </span>
            ))}
          </div>
          <span className="splash__word"><Logo className="splash__logo" />{t('app.name')}</span>
        </div>
      )}
    </div>
  );
}
