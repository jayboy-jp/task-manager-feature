import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { ConfirmDialog } from '@/components/shared/ConfirmDialog';
import { EmptyState } from '@/components/shared/EmptyState';
import { ErrorState } from '@/components/shared/ErrorState';
import { PageHeader } from '@/components/shared/PageHeader';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Pagination } from '@/components/ui/pagination';
import { SegmentedControl } from '@/components/ui/segmented-control';
import { useHotkeys } from '@/hooks/use-hotkeys';
import { useMediaQuery } from '@/hooks/use-media-query';
import { useAuth } from '@/lib/auth-context';
import { appEvents } from '@/lib/events';
import { errorMessage } from '@/lib/errors';
import { pluralize } from '@/lib/format';
import type { Task } from '@/lib/types';
import { LayoutGrid, List, Plus, Sparkles } from 'lucide-react';
import { useDeleteTask, useStatusChange, useTasks, type TaskScope } from '../api';
import { activeFilterCount, type TaskView } from '../filters';
import { useTaskFilters } from '../use-task-filters';
import { TaskBoard } from './TaskBoard';
import { TaskDrawer } from './TaskDrawer';
import { TaskList, TaskListSkeleton } from './TaskList';
import { TaskSearch } from './TaskSearch';
import { TaskToolbar } from './TaskToolbar';

const VIEW_OPTIONS = [
  { value: 'list', label: 'List', icon: <List aria-hidden="true" /> },
  { value: 'board', label: 'Board', icon: <LayoutGrid aria-hidden="true" /> },
] as const;

/**
 * The tasks screen, shared by `/tasks` (scope `mine`) and `/admin/tasks` (scope `all`, admins only):
 * toolbar, list or board, and the route-driven drawer. All state that should survive a reload lives in the URL.
 */
export function TasksWorkspace({ scope }: { scope: TaskScope }) {
  const base = scope === 'all' ? '/admin/tasks' : '/tasks';
  const { isAdmin } = useAuth();
  const {
    filters,
    view,
    openTask,
    drawerState,
    setFilters,
    clearFilters,
    setView,
    openDrawer,
    closeDrawer,
    taskHref,
  } = useTaskFilters(base);
  const wide = useMediaQuery('(min-width: 768px)', true);
  // The board needs width: on a phone the same URL shows the list.
  const shownView: TaskView = view === 'board' && wide ? 'board' : 'list';
  const showOwner = isAdmin && scope === 'all';

  const list = useTasks(filters, scope, shownView === 'list');
  const changeStatus = useStatusChange();
  const deleteTask = useDeleteTask();
  const [deleting, setDeleting] = useState<Task | null>(null);

  useHotkeys({ v: () => wide && setView(shownView === 'board' ? 'list' : 'board') });

  // A page that no longer exists (the last row of the last page was deleted, or a hand-edited URL): go to the last one.
  const meta = list.data?.meta;
  useEffect(() => {
    if (meta && !list.isFetching && list.data?.data.length === 0 && filters.page > 1) {
      setFilters({ page: meta.total_pages }, { replace: true });
    }
  }, [meta, list.isFetching, list.data, filters.page, setFilters]);

  function confirmDelete() {
    const task = deleting;
    setDeleting(null);
    if (!task) return;
    deleteTask.mutate(task.id, {
      onSuccess: () => {
        toast.success('Task deleted');
        if (openTask?.kind === 'edit' && openTask.id === task.id) closeDrawer();
      },
      onError: (error) => toast.error(errorMessage(error), { duration: 8000 }),
    });
  }

  const filtered = activeFilterCount(filters) > 0;
  const layout = wide ? 'table' : 'cards';

  let content;
  if (shownView === 'board') {
    content = (
      <TaskBoard
        filters={filters}
        scope={scope}
        showOwner={showOwner}
        onStatusChange={changeStatus}
        onEdit={(task) => openDrawer(task.id)}
        onDelete={setDeleting}
        onAdd={(status) => openDrawer('new', { status })}
        taskHref={taskHref}
      />
    );
  } else if (list.isError && !list.data) {
    content = <ErrorState error={list.error} onRetry={() => void list.refetch()} />;
  } else if (!list.data) {
    content = <TaskListSkeleton layout={layout} />;
  } else if (list.data.data.length === 0) {
    content = filtered ? (
      <EmptyState
        title="No tasks match these filters."
        description="Try removing a filter or searching for something else."
        action={
          <Button variant="outline" onClick={clearFilters}>
            Clear filters
          </Button>
        }
      />
    ) : (
      <EmptyState
        title="No tasks yet"
        description="Add your first one, or describe it in a sentence with Smart add."
        action={
          <>
            <Button onClick={() => openDrawer('new')}>
              <Plus aria-hidden="true" />
              New task
            </Button>
            <Button variant="outline" onClick={() => appEvents.emit('smart-add:open')}>
              <Sparkles className="text-primary-text" aria-hidden="true" />
              Smart add
            </Button>
          </>
        }
      />
    );
  } else {
    content = (
      <div className="flex flex-col gap-4">
        {list.isError && (
          <Alert
            tone="danger"
            title="We couldn't refresh this list"
            action={
              <Button variant="outline" size="sm" onClick={() => void list.refetch()}>
                Retry
              </Button>
            }
          >
            {errorMessage(list.error)}
          </Alert>
        )}
        <TaskList
          tasks={list.data.data}
          query={filters.q}
          showOwner={showOwner}
          layout={layout}
          stale={list.isPlaceholderData}
          taskHref={taskHref}
          onStatusChange={changeStatus}
          onEdit={(task) => openDrawer(task.id)}
          onDelete={setDeleting}
          onOwnerClick={(ownerId) => setFilters({ ownerId })}
        />
        <Pagination
          page={list.data.meta.page}
          perPage={list.data.meta.per_page}
          total={list.data.meta.total}
          onPageChange={(page) => setFilters({ page })}
          onPerPageChange={(perPage) => setFilters({ perPage })}
        />
      </div>
    );
  }

  return (
    <div className="flex flex-col gap-4">
      <PageHeader
        breadcrumb={scope === 'all' ? [{ label: 'Admin' }] : undefined}
        title={scope === 'all' ? 'All tasks' : 'Tasks'}
        count={shownView === 'list' && meta ? pluralize(meta.total, 'task') : undefined}
        actions={
          wide ? (
            <SegmentedControl<TaskView>
              aria-label="View"
              value={shownView}
              onValueChange={setView}
              options={VIEW_OPTIONS}
            />
          ) : undefined
        }
      />
      {scope === 'all' && (
        <Alert tone="info">
          You&apos;re viewing everyone&apos;s tasks. Changes to other people&apos;s tasks are recorded in the
          audit log.
        </Alert>
      )}
      <TaskSearch value={filters.q} onSearch={(q) => setFilters({ q }, { replace: true })} />
      <TaskToolbar
        filters={filters}
        view={shownView}
        showOwner={showOwner}
        counts={list.data?.meta.status_counts}
        onChange={setFilters}
        onClear={clearFilters}
      />
      {content}

      <ConfirmDialog
        open={deleting !== null}
        title={`Delete "${deleting?.title ?? ''}"?`}
        body="This can't be undone."
        confirmLabel="Delete"
        tone="danger"
        onConfirm={confirmDelete}
        onCancel={() => setDeleting(null)}
      />
      {openTask && (
        <TaskDrawer
          key={openTask.kind === 'edit' ? openTask.id : 'new'}
          target={openTask}
          state={drawerState}
          onClose={closeDrawer}
          onDelete={setDeleting}
        />
      )}
    </div>
  );
}
