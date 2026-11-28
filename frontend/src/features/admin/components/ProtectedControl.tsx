import { useId, type ReactNode } from 'react';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';

/**
 * Wraps a control that is disabled for a reason. A disabled control can neither take focus nor show a tooltip, so the
 * wrapper is the focus stop: sighted users get the reason in a tooltip, screen readers read it as the control's description.
 */
export function ProtectedControl({ reason, children }: { reason: string; children: ReactNode }) {
  const reasonId = useId();
  return (
    <Tooltip>
      <TooltipTrigger asChild>
        {/* eslint-disable-next-line jsx-a11y/no-noninteractive-tabindex -- the focus stop that makes the tooltip reachable */}
        <span tabIndex={0} aria-describedby={reasonId} className="inline-flex rounded-md">
          {children}
        </span>
      </TooltipTrigger>
      <TooltipContent>{reason}</TooltipContent>
      <span id={reasonId} className="sr-only">
        {reason}
      </span>
    </Tooltip>
  );
}
