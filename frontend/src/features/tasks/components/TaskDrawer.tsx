import { zodResolver } from '@hookform/resolvers/zod';
import { ChevronDown, ChevronUp, ChevronsUp, Equal, Trash2 } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { useForm } from 'react-hook-form';
import { toast } from 'sonner';
import { ConfirmDialog } from '@/components/shared/ConfirmDialog';
import { StatusIcon } from '@/components/shared/StatusIcon';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-picker';
import {
  Form,
  FormControl,
  FormDescription,
  FormField,
  FormItem,
  FormLabel,
  FormMessage,
} from '@/components/ui/form';
import { Input } from '@/components/ui/input';
import { SegmentedControl } from '@/components/ui/segmented-control';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Skeleton } from '@/components/ui/skeleton';
import { Textarea } from '@/components/ui/textarea';
import { useHotkeys } from '@/hooks/use-hotkeys';
import { ApiError } from '@/lib/api-client';
import { useAuth } from '@/lib/auth-context';
import { errorMessage, firstFieldErrors } from '@/lib/errors';
import { formatDate, formatRelative } from '@/lib/format';
import type { Task, TaskPriority, TaskStatus } from '@/lib/types';
import { useCreateTask, useOwnerOptions, useTask, useUpdateTask } from '../api';
import {
  CATEGORIES,
  CATEGORY_LABELS,
  DESCRIPTION_COUNTER_FROM,
  DESCRIPTION_MAX,
  PRIORITIES,
  PRIORITY_LABELS,
  STATUS_LABELS,
  STATUSES,
  TITLE_COUNTER_FROM,
  TITLE_MAX,
} from '../constants';
import { EMPTY_FORM, toCreatePayload, toFormValues, toPatch } from '../form';
import { flashTask } from '../flash';
import { taskFormSchema, type TaskFormValues } from '../schemas';
import type { DrawerState, OpenTask } from '../use-task-filters';
import { SuggestAttributes } from './SuggestAttributes';

const PRIORITY_ICONS = { low: ChevronDown, medium: Equal, high: ChevronUp, urgent: ChevronsUp } as const;

interface TaskDrawerProps {
  target: NonNullable<OpenTask>;
  state: DrawerState | null;
  onClose: () => void;
  onDelete: (task: Task) => void;
}

/**
 * The create / edit drawer. It is route-driven (`/tasks/new`, `/tasks/:id`) and asks "Discard changes?" before
 * closing a form with unsaved edits (Esc, the X button and a click on the scrim all go through `requestClose`).
 */
export function TaskDrawer({ target, state, onClose, onDelete }: TaskDrawerProps) {
  const dirty = useRef(false);
  const [confirmDiscard, setConfirmDiscard] = useState(false);
  const editing = target.kind === 'edit';
  const trackDirty = useCallback((value: boolean) => {
    dirty.current = value;
  }, []);

  function requestClose() {
    if (dirty.current) setConfirmDiscard(true);
    else onClose();
  }

  return (
    <>
      <Sheet open onOpenChange={(open) => !open && requestClose()}>
        <SheetContent className="gap-0 p-0">
          <SheetHeader className="border-b border-border px-6 py-4">
            <SheetTitle>{editing ? 'Edit task' : 'New task'}</SheetTitle>
            <SheetDescription className="sr-only">
              {editing ? 'Change the details of this task.' : 'Fill in the details of the new task.'}
            </SheetDescription>
          </SheetHeader>
          {target.kind === 'edit' ? (
            <EditBody
              id={target.id}
              onDirtyChange={trackDirty}
              onClose={onClose}
              onCancel={requestClose}
              onDelete={onDelete}
            />
          ) : (
            <TaskForm
              initial={{ ...EMPTY_FORM, ...(state?.status && { status: state.status }), ...state?.prefill }}
              onDirtyChange={trackDirty}
              onSaved={onClose}
              onCancel={requestClose}
            />
          )}
        </SheetContent>
      </Sheet>
      <ConfirmDialog
        open={confirmDiscard}
        title="Discard changes?"
        body="Your edits to this task have not been saved."
        confirmLabel="Discard"
        cancelLabel="Keep editing"
        tone="danger"
        onConfirm={() => {
          setConfirmDiscard(false);
          dirty.current = false;
          onClose();
        }}
        onCancel={() => setConfirmDiscard(false)}
      />
    </>
  );
}

function EditBody({
  id,
  onDirtyChange,
  onClose,
  onCancel,
  onDelete,
}: {
  id: number;
  onDirtyChange: (dirty: boolean) => void;
  onClose: () => void;
  onCancel: () => void;
  onDelete: (task: Task) => void;
}) {
  const query = useTask(id);
  if (query.data) {
    return (
      <TaskForm
        key={query.data.id}
        task={query.data}
        initial={toFormValues(query.data)}
        onDirtyChange={onDirtyChange}
        onSaved={onClose}
        onCancel={onCancel}
        onDelete={onDelete}
      />
    );
  }
  if (query.isError) {
    const status = query.error instanceof ApiError ? query.error.status : 0;
    const message =
      status === 404
        ? "This task doesn't exist or was deleted."
        : status === 403
          ? "You don't have access to this task."
          : errorMessage(query.error);
    return (
      <div className="flex flex-col gap-4 p-6">
        <Alert
          tone="danger"
          title={message}
          action={
            status === 404 || status === 403 ? undefined : (
              <Button variant="outline" size="sm" onClick={() => void query.refetch()}>
                Retry
              </Button>
            )
          }
        />
        <div>
          <Button variant="outline" onClick={onClose}>
            Back to tasks
          </Button>
        </div>
      </div>
    );
  }
  return (
    <div role="status" aria-label="Loading task" className="flex flex-col gap-5 p-6">
      <Skeleton className="h-9 w-full" />
      <Skeleton className="h-24 w-full" />
      <Skeleton className="h-9 w-2/3" />
      <Skeleton className="h-9 w-1/2" />
    </div>
  );
}

function Counter({ length, from, max }: { length: number; from: number; max: number }) {
  if (length < from) return null;
  return (
    <span aria-live="polite" className={length > max ? 'text-danger-text' : 'text-muted-foreground'}>
      {length}/{max}
    </span>
  );
}

function TaskForm({
  task,
  initial,
  onDirtyChange,
  onSaved,
  onCancel,
  onDelete,
}: {
  task?: Task;
  initial: TaskFormValues;
  onDirtyChange: (dirty: boolean) => void;
  onSaved: () => void;
  onCancel: () => void;
  onDelete?: (task: Task) => void;
}) {
  const { user, isAdmin } = useAuth();
  const create = useCreateTask();
  const update = useUpdateTask();
  const owners = useOwnerOptions(isAdmin);
  const [banner, setBanner] = useState<string | null>(null);

  const form = useForm<TaskFormValues>({
    resolver: zodResolver(taskFormSchema),
    mode: 'onTouched',
    // Admins pick the owner (default: themselves); everyone else's tasks are always their own.
    defaultValues: { ...initial, user_id: initial.user_id || (isAdmin && user ? String(user.id) : '') },
  });
  const { formState, watch, setValue, setError, setFocus, reset, handleSubmit } = form;
  const { isDirty, isSubmitting, dirtyFields } = formState;

  useEffect(() => onDirtyChange(isDirty), [isDirty, onDirtyChange]);

  // A refetch (window focus, list invalidation) brings fresh data: take it unless the user is mid-edit.
  const freshValues = task ? JSON.stringify(toFormValues(task)) : '';
  useEffect(() => {
    if (task && !isDirty) reset(toFormValues(task));
    // Only a change in the server's copy matters here; `isDirty` and `reset` are read at that moment.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [freshValues]);

  function applyServerErrors(error: unknown) {
    const fields = firstFieldErrors(error);
    const known = Object.keys(EMPTY_FORM);
    const unmatched: string[] = [];
    let first: keyof TaskFormValues | null = null;
    for (const [name, message] of Object.entries(fields)) {
      if (known.includes(name)) {
        setError(name as keyof TaskFormValues, { type: 'server', message });
        first ??= name as keyof TaskFormValues;
      } else {
        unmatched.push(message);
      }
    }
    if (first) {
      setFocus(first);
      if (unmatched.length) setBanner(unmatched.join(' '));
      return;
    }
    setBanner(errorMessage(error));
  }

  const submit = handleSubmit(async (values) => {
    setBanner(null);
    try {
      let saved: Task;
      if (task) {
        const changed = Object.keys(dirtyFields) as (keyof TaskFormValues)[];
        if (changed.length === 0) {
          onSaved();
          return;
        }
        saved = await update.mutateAsync({ id: task.id, patch: toPatch(values, changed) });
      } else {
        saved = await create.mutateAsync(toCreatePayload(values, user?.id ?? 0));
      }
      onDirtyChange(false);
      flashTask(saved.id);
      toast.success('Task saved');
      onSaved();
    } catch (error) {
      applyServerErrors(error);
    }
  });

  useHotkeys({
    'mod+enter': (event) => {
      event.preventDefault();
      void submit();
    },
  });

  const title = watch('title');
  const description = watch('description');
  const ownerId = watch('user_id');
  const newOwnerName =
    task && ownerId !== String(task.user_id)
      ? owners.data?.users.find((u) => String(u.id) === ownerId)?.name
      : undefined;

  return (
    <Form {...form}>
      <form onSubmit={submit} noValidate className="flex min-h-0 flex-1 flex-col">
        <fieldset disabled={isSubmitting} className="min-h-0 flex-1 overflow-y-auto px-6 py-5">
          <legend className="sr-only">Task details</legend>
          <div className="flex flex-col gap-5">
            {banner && (
              <Alert
                tone="danger"
                title="We couldn't save this task"
                action={
                  <Button variant="outline" size="sm" onClick={() => void submit()}>
                    Retry
                  </Button>
                }
              >
                {banner}
              </Alert>
            )}

            <FormField
              control={form.control}
              name="title"
              render={({ field }) => (
                <FormItem>
                  <div className="flex items-baseline justify-between gap-2">
                    <FormLabel>Title</FormLabel>
                    <Counter length={title.length} from={TITLE_COUNTER_FROM} max={TITLE_MAX} />
                  </div>
                  <FormControl>
                    <Input {...field} autoComplete="off" placeholder="What needs doing?" />
                  </FormControl>
                  <FormMessage />
                </FormItem>
              )}
            />

            <FormField
              control={form.control}
              name="description"
              render={({ field }) => (
                <FormItem>
                  <div className="flex items-baseline justify-between gap-2">
                    <FormLabel optional>Description</FormLabel>
                    <Counter
                      length={description.length}
                      from={DESCRIPTION_COUNTER_FROM}
                      max={DESCRIPTION_MAX}
                    />
                  </div>
                  <FormControl>
                    <Textarea {...field} rows={4} className="max-h-60 min-h-24 resize-y" />
                  </FormControl>
                  <FormMessage />
                </FormItem>
              )}
            />

            <FormField
              control={form.control}
              name="status"
              render={({ field }) => (
                <FormItem>
                  <span className="text-sm font-medium">Status</span>
                  <SegmentedControl
                    aria-label="Status"
                    value={field.value}
                    onValueChange={(value: TaskStatus) => field.onChange(value)}
                    options={STATUSES.map((value) => ({
                      value,
                      label: STATUS_LABELS[value],
                      icon: <StatusIcon status={value} className="size-4" />,
                    }))}
                    className="self-start"
                  />
                  <FormMessage />
                </FormItem>
              )}
            />

            <FormField
              control={form.control}
              name="priority"
              render={({ field }) => (
                <FormItem>
                  <span className="text-sm font-medium">Priority</span>
                  <SegmentedControl
                    aria-label="Priority"
                    value={field.value}
                    onValueChange={(value: TaskPriority) => field.onChange(value)}
                    options={PRIORITIES.map((value) => {
                      const Icon = PRIORITY_ICONS[value];
                      return { value, label: PRIORITY_LABELS[value], icon: <Icon aria-hidden="true" /> };
                    })}
                    className="self-start"
                  />
                  <FormMessage />
                </FormItem>
              )}
            />

            <FormField
              control={form.control}
              name="category"
              render={({ field }) => (
                <FormItem>
                  <FormLabel optional>Category</FormLabel>
                  <Select
                    value={field.value === '' ? 'none' : field.value}
                    onValueChange={(value) => field.onChange(value === 'none' ? '' : value)}
                  >
                    <FormControl>
                      <SelectTrigger>
                        <SelectValue />
                      </SelectTrigger>
                    </FormControl>
                    <SelectContent>
                      <SelectItem value="none">{CATEGORY_LABELS.none}</SelectItem>
                      {CATEGORIES.map((value) => (
                        <SelectItem key={value} value={value}>
                          {CATEGORY_LABELS[value]}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                  <FormMessage />
                </FormItem>
              )}
            />

            <SuggestAttributes
              title={title}
              description={description}
              onApply={(suggestion) => {
                setValue('priority', suggestion.priority, { shouldDirty: true });
                if (suggestion.category) setValue('category', suggestion.category, { shouldDirty: true });
              }}
            />

            <FormField
              control={form.control}
              name="due_date"
              render={({ field }) => (
                <FormItem>
                  <FormLabel optional>Due date</FormLabel>
                  <FormControl>
                    <DateField
                      value={field.value}
                      onValueChange={field.onChange}
                      onBlur={field.onBlur}
                      name={field.name}
                    />
                  </FormControl>
                  <FormMessage />
                </FormItem>
              )}
            />

            {isAdmin && (
              <FormField
                control={form.control}
                name="user_id"
                render={({ field }) => (
                  <FormItem>
                    <FormLabel>Assign to</FormLabel>
                    <Select value={field.value} onValueChange={field.onChange}>
                      <FormControl>
                        <SelectTrigger>
                          <SelectValue placeholder="Choose an owner" />
                        </SelectTrigger>
                      </FormControl>
                      <SelectContent>
                        {!owners.data?.users.some((u) => String(u.id) === field.value) &&
                          field.value !== '' && (
                            <SelectItem value={field.value}>
                              {task?.owner.name ?? user?.name ?? `User #${field.value}`}
                            </SelectItem>
                          )}
                        {owners.data?.users.map((owner) => (
                          <SelectItem key={owner.id} value={String(owner.id)} disabled={!owner.is_active}>
                            {owner.name}
                            {owner.is_active ? '' : ' (deactivated)'}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                    {newOwnerName && (
                      <FormDescription>This moves the task to {newOwnerName}&apos;s list.</FormDescription>
                    )}
                    <FormMessage />
                  </FormItem>
                )}
              />
            )}

            {task && (
              <p className="text-xs text-muted-foreground">
                Created {formatDate(task.created_at, 'd MMM')} by {task.owner.name} &middot; Updated{' '}
                {formatRelative(task.updated_at)}
                {task.completed_at && <> &middot; Completed {formatDate(task.completed_at, 'd MMM')}</>}
              </p>
            )}
          </div>
        </fieldset>

        <div className="flex items-center gap-2 border-t border-border px-6 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]">
          {task && onDelete && (
            <Button
              variant="ghost"
              className="text-danger-text hover:bg-danger-soft"
              onClick={() => onDelete(task)}
              disabled={isSubmitting}
            >
              <Trash2 aria-hidden="true" />
              Delete
            </Button>
          )}
          <div className="ml-auto flex gap-2">
            <Button variant="outline" onClick={onCancel} disabled={isSubmitting}>
              Cancel
            </Button>
            <Button type="submit" loading={isSubmitting}>
              Save task
            </Button>
          </div>
        </div>
      </form>
    </Form>
  );
}
