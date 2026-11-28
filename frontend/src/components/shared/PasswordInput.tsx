import { Eye, EyeOff } from 'lucide-react';
import { forwardRef, useState, type InputHTMLAttributes, type KeyboardEvent } from 'react';
import { Input } from '@/components/ui/input';

type PasswordInputProps = Omit<InputHTMLAttributes<HTMLInputElement>, 'type'>;

/** Show/hide toggle plus a Caps Lock hint. Paste stays allowed (WCAG 3.3.8). */
export const PasswordInput = forwardRef<HTMLInputElement, PasswordInputProps>(
  ({ onKeyUp, onBlur, ...props }, ref) => {
    const [visible, setVisible] = useState(false);
    const [capsLock, setCapsLock] = useState(false);

    const detectCapsLock = (event: KeyboardEvent<HTMLInputElement>) => {
      setCapsLock(event.getModifierState('CapsLock'));
      onKeyUp?.(event);
    };

    return (
      <div className="flex flex-col gap-1">
        <Input
          ref={ref}
          type={visible ? 'text' : 'password'}
          onKeyUp={detectCapsLock}
          onBlur={(event) => {
            setCapsLock(false);
            onBlur?.(event);
          }}
          endAdornment={
            <button
              type="button"
              aria-label={visible ? 'Hide password' : 'Show password'}
              aria-pressed={visible}
              onClick={() => setVisible((v) => !v)}
              className="grid size-8 place-items-center rounded-md text-muted-foreground transition-colors hover:bg-surface-muted hover:text-foreground"
            >
              {visible ? (
                <EyeOff className="size-4" aria-hidden="true" />
              ) : (
                <Eye className="size-4" aria-hidden="true" />
              )}
            </button>
          }
          {...props}
        />
        {capsLock && (
          <p role="status" className="text-xs text-warning-text">
            Caps Lock is on
          </p>
        )}
      </div>
    );
  },
);
PasswordInput.displayName = 'PasswordInput';
