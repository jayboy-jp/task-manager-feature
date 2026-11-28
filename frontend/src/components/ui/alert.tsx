import { cva, type VariantProps } from 'class-variance-authority';
import { AlertTriangle, CheckCircle2, Info, OctagonAlert, X } from 'lucide-react';
import type { HTMLAttributes, ReactNode } from 'react';
import { cn } from '@/lib/utils';

const alertVariants = cva('flex items-start gap-3 rounded-lg border px-4 py-3 text-sm', {
  variants: {
    tone: {
      info: 'border-info/30 bg-info-soft text-foreground [&>svg]:text-info',
      success: 'border-success/30 bg-success-soft text-foreground [&>svg]:text-success-text',
      warning: 'border-warning/30 bg-warning-soft text-foreground [&>svg]:text-warning-text',
      danger: 'border-danger/30 bg-danger-soft text-foreground [&>svg]:text-danger-text',
    },
  },
  defaultVariants: { tone: 'info' },
});

const icons = { info: Info, success: CheckCircle2, warning: AlertTriangle, danger: OctagonAlert } as const;

interface AlertProps
  extends Omit<HTMLAttributes<HTMLDivElement>, 'title'>, VariantProps<typeof alertVariants> {
  title?: ReactNode;
  /** A trailing control, for example a Retry button. */
  action?: ReactNode;
  /** Shows a close button when given. Blocking alerts omit it. */
  onDismiss?: () => void;
}

/** `role="alert"` for danger and warning (announced at once), `role="status"` otherwise (announced politely). */
export function Alert({
  className,
  tone = 'info',
  title,
  action,
  onDismiss,
  children,
  ...props
}: AlertProps) {
  const Icon = icons[tone ?? 'info'];
  return (
    <div
      role={tone === 'danger' || tone === 'warning' ? 'alert' : 'status'}
      className={cn(alertVariants({ tone }), className)}
      {...props}
    >
      <Icon className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
      <div className="min-w-0 flex-1">
        {title && <p className="font-medium">{title}</p>}
        {children && <div className={cn(title && 'mt-0.5 text-muted-foreground')}>{children}</div>}
      </div>
      {action}
      {onDismiss && (
        <button
          type="button"
          aria-label="Dismiss"
          onClick={onDismiss}
          className="-m-1 grid size-7 shrink-0 place-items-center rounded-md text-muted-foreground hover:bg-surface-muted hover:text-foreground"
        >
          <X className="size-4" aria-hidden="true" />
        </button>
      )}
    </div>
  );
}
