import { Skeleton } from '@/components/ui/skeleton';

/** Same grid as the loaded dashboard, so nothing jumps when the numbers arrive. */
export function TilesSkeleton() {
  return (
    <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
      {[0, 1, 2, 3].map((i) => (
        <div key={i} className="rounded-lg bg-surface shadow-sm p-5">
          <Skeleton className="h-4 w-16" />
          <Skeleton className="mt-3 h-9 w-14" />
          <Skeleton className="mt-2 h-3 w-24" />
        </div>
      ))}
    </div>
  );
}

export function FigureSkeleton({ className }: { className?: string }) {
  return (
    <div className={`rounded-lg bg-surface shadow-sm p-5 ${className ?? ''}`}>
      <Skeleton className="h-5 w-32" />
      <Skeleton className="mt-5 h-28 w-full" />
    </div>
  );
}

export function ListSkeleton() {
  return (
    <div className="flex flex-col gap-3" aria-hidden="true">
      {[0, 1, 2].map((i) => (
        <Skeleton key={i} className="h-8 w-full" />
      ))}
    </div>
  );
}
