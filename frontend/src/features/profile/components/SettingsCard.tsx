import { useId, type ReactNode } from 'react';

interface SettingsCardProps {
  title: string;
  description?: string;
  children: ReactNode;
}

/** One self-contained settings section: it saves on its own, so each card is a labelled region. */
export function SettingsCard({ title, description, children }: SettingsCardProps) {
  const headingId = useId();
  return (
    <section
      aria-labelledby={headingId}
      className="rounded-lg bg-surface shadow-sm p-[var(--card-p)] text-foreground sm:p-6"
    >
      <h2 id={headingId} className="text-xl font-medium tracking-tight">
        {title}
      </h2>
      {description && <p className="mt-0.5 text-sm text-muted-foreground">{description}</p>}
      <div className="mt-5">{children}</div>
    </section>
  );
}
