import { Check, Circle } from 'lucide-react';
import { cn } from '@/lib/utils';
import { estimateStrength, type StrengthContext, type StrengthLevel } from '../password-strength';
import { PASSWORD_RULES } from '../schemas';

const SEGMENT_FILL: Record<StrengthLevel, string> = {
  0: 'bg-surface-muted',
  1: 'bg-danger',
  2: 'bg-warning',
  3: 'bg-info',
  4: 'bg-success',
};

interface PasswordStrengthMeterProps {
  password: string;
  /** Name and e-mail typed so far: the estimate penalises passwords that embed them. */
  context?: StrengthContext;
  className?: string;
}

/**
 * A live checklist of the three rules the server enforces plus an advisory four-segment meter. Only the checklist is
 * announced (polite live region); the meter is decorative with its label as text, so a screen reader is not flooded.
 */
export function PasswordStrengthMeter({ password, context, className }: PasswordStrengthMeterProps) {
  const strength = estimateStrength(password, context);
  return (
    <div className={cn('flex flex-col gap-2.5', className)}>
      <div className="flex items-center gap-3">
        <div aria-hidden="true" className="grid flex-1 grid-cols-4 gap-1">
          {([1, 2, 3, 4] as const).map((segment) => (
            <span
              key={segment}
              className={cn(
                'h-1.5 rounded-full transition-colors duration-200',
                segment <= strength.level ? SEGMENT_FILL[strength.level] : 'bg-surface-muted',
              )}
            />
          ))}
        </div>
        <span
          data-testid="strength-label"
          className="w-14 text-right text-xs font-medium text-muted-foreground"
        >
          {strength.label}
        </span>
      </div>
      {strength.hint && <p className="text-xs text-muted-foreground">{strength.hint}</p>}
      <ul aria-live="polite" aria-label="Password requirements" className="flex flex-col gap-1">
        {PASSWORD_RULES.map((rule) => {
          const met = rule.test(password);
          const Icon = met ? Check : Circle;
          return (
            <li
              key={rule.id}
              className={cn(
                'flex items-center gap-2 text-xs',
                met ? 'text-success-text' : 'text-muted-foreground',
              )}
            >
              <Icon className="size-3.5 shrink-0" aria-hidden="true" strokeWidth={met ? 2.5 : 1.75} />
              {rule.label}
              <span className="sr-only">{met ? ', met' : ', not met yet'}</span>
            </li>
          );
        })}
      </ul>
    </div>
  );
}
