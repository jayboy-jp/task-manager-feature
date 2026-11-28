import { zodResolver } from '@hookform/resolvers/zod';
import { Sparkles } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useForm } from 'react-hook-form';
import { useNavigate } from 'react-router';
import { toast } from 'sonner';
import { ErrorState } from '@/components/shared/ErrorState';
import { SourceBadge } from '@/components/shared/SourceBadge';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Form, FormControl, FormField, FormItem, FormLabel, FormMessage } from '@/components/ui/form';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { Textarea } from '@/components/ui/textarea';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { useCreateTask } from '@/features/tasks/api';
import { CATEGORIES, CATEGORY_LABELS, PRIORITIES, PRIORITY_LABELS } from '@/features/tasks/constants';
import { flashTask } from '@/features/tasks/flash';
import { EMPTY_FORM, toCreatePayload } from '@/features/tasks/form';
import { previewFormSchema, type PreviewFormValues } from '@/features/tasks/schemas';
import type { DrawerState } from '@/features/tasks/use-task-filters';
import { ApiError } from '@/lib/api-client';
import { appEvents } from '@/lib/events';
import { firstFieldErrors } from '@/lib/errors';
import { useAiStatus, useParseTask, type AiStatus, type ParsedTask } from './api';

const TEXT_MAX = 2000;
const EXAMPLES = [
  'Call the dentist next Friday, high priority',
  'Pay the electricity bill by Friday, it is urgent',
  'Buy groceries tomorrow evening',
] as const;

/** Mounted once in the app shell. Opens on the `smart-add:open` event (the `Q` shortcut and the top bar button). */
export function SmartAddDialog() {
  const [open, setOpen] = useState(false);
  useEffect(() => appEvents.on('smart-add:open', () => setOpen(true)), []);

  return (
    <Dialog open={open} onOpenChange={setOpen}>
      {/* The flow lives inside the content, so closing the dialog (Esc, scrim, X) discards its state and cancels any request. */}
      <DialogContent size="md">
        <DialogHeader>
          <DialogTitle className="flex items-center gap-2">
            <Sparkles className="size-5 text-primary-text" aria-hidden="true" />
            Smart add
          </DialogTitle>
          <DialogDescription>
            Describe a task in a sentence. You will review it before anything is saved.
          </DialogDescription>
        </DialogHeader>
        <SmartAddFlow onClose={() => setOpen(false)} />
      </DialogContent>
    </Dialog>
  );
}

function privacyNote(status: AiStatus | undefined): string {
  if (!status) return '';
  return status.provider === 'claude'
    ? 'Your text is sent to Claude (Anthropic) to be parsed.'
    : 'Parsed on this server. Your text is not sent anywhere.';
}

function SmartAddFlow({ onClose }: { onClose: () => void }) {
  const navigate = useNavigate();
  const status = useAiStatus();
  const parse = useParseTask();
  const [text, setText] = useState('');
  const controller = useRef<AbortController | null>(null);

  // Closing the dialog while the model is still thinking cancels the request.
  useEffect(() => () => controller.current?.abort(), []);

  const unavailable = status.data?.enabled === false;

  function createPreview() {
    const trimmed = text.trim();
    if (!trimmed || unavailable || parse.isPending) return;
    controller.current?.abort();
    controller.current = new AbortController();
    parse.mutate({ text: trimmed, signal: controller.current.signal });
  }

  function addManually() {
    onClose();
    navigate('/tasks/new');
  }

  if (parse.data) {
    return (
      <PreviewCard parsed={parse.data} status={status.data} onBack={() => parse.reset()} onClose={onClose} />
    );
  }

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-col gap-1.5">
        <div className="flex items-baseline justify-between">
          <Label htmlFor="smart-add-text">Describe your task</Label>
          {text.length > TEXT_MAX - 200 && (
            <span className="text-xs text-muted-foreground">
              {text.length}/{TEXT_MAX}
            </span>
          )}
        </div>
        <Textarea
          id="smart-add-text"
          rows={4}
          maxLength={TEXT_MAX}
          value={text}
          disabled={parse.isPending}
          placeholder="Call the dentist next Friday, high priority"
          onChange={(event) => setText(event.target.value)}
          onKeyDown={(event) => {
            if ((event.metaKey || event.ctrlKey) && event.key === 'Enter') {
              event.preventDefault();
              createPreview();
            }
          }}
        />
        <div className="flex flex-wrap gap-1.5" role="group" aria-label="Examples">
          {EXAMPLES.map((example) => (
            <Button
              key={example}
              variant="outline"
              size="sm"
              className="h-auto whitespace-normal py-1 text-left font-normal"
              disabled={parse.isPending}
              onClick={() => setText(example)}
            >
              {example}
            </Button>
          ))}
        </div>
      </div>

      {parse.isPending && (
        <div role="status" className="flex flex-col gap-2">
          <p className="text-sm text-muted-foreground">Reading your note...</p>
          <Skeleton className="h-24 w-full" />
        </div>
      )}

      {unavailable && (
        <Alert tone="warning" title="Smart add isn't available right now">
          The AI provider isn&apos;t configured on this server. You can still add the task yourself.
        </Alert>
      )}

      {parse.isError && (
        <ParseError error={parse.error} onRetry={createPreview} onAddManually={addManually} />
      )}

      <p className="text-xs text-muted-foreground">{privacyNote(status.data)}</p>

      <div className="flex justify-end gap-2">
        {unavailable && (
          <Button variant="outline" onClick={addManually}>
            Add manually
          </Button>
        )}
        <Button
          onClick={createPreview}
          loading={parse.isPending}
          disabled={text.trim() === '' || unavailable}
        >
          Create preview
        </Button>
      </div>
    </div>
  );
}

function ParseError({
  error,
  onRetry,
  onAddManually,
}: {
  error: unknown;
  onRetry: () => void;
  onAddManually: () => void;
}) {
  const status = error instanceof ApiError ? error.status : 0;
  if (status === 422) {
    return <Alert tone="warning">We couldn&apos;t find a task in that text. Try saying what and when.</Alert>;
  }
  if (status === 429) {
    const retryAfter = error instanceof ApiError ? error.retryAfter : undefined;
    const wait = retryAfter
      ? `Try again in ${Math.max(1, Math.ceil(retryAfter / 60))} min, or add`
      : 'Try again later, or add';
    return (
      <Alert tone="warning" title="AI quota used up for now">
        {`You've used your AI quota for now. ${wait} the task manually.`}
      </Alert>
    );
  }
  return (
    <div className="rounded-lg border border-border">
      <ErrorState error={error} title="Smart add couldn't read that" onRetry={onRetry} className="py-6" />
      <div className="flex justify-center pb-4">
        <Button variant="ghost" onClick={onAddManually}>
          Add manually
        </Button>
      </div>
    </div>
  );
}

function PreviewCard({
  parsed,
  status,
  onBack,
  onClose,
}: {
  parsed: ParsedTask;
  status: AiStatus | undefined;
  onBack: () => void;
  onClose: () => void;
}) {
  const navigate = useNavigate();
  const create = useCreateTask();
  const { suggestion } = parsed;
  const form = useForm<PreviewFormValues>({
    resolver: zodResolver(previewFormSchema),
    mode: 'onTouched',
    defaultValues: {
      title: suggestion.title,
      description: suggestion.description ?? '',
      priority: suggestion.priority,
      category: suggestion.category ?? '',
      due_date: suggestion.due_date ?? '',
    },
  });
  const [failure, setFailure] = useState<string | null>(null);

  const submit = form.handleSubmit(async (values) => {
    setFailure(null);
    try {
      const task = await create.mutateAsync(
        toCreatePayload({ ...EMPTY_FORM, ...values, status: suggestion.status }, 0),
      );
      flashTask(task.id);
      toast.success('Task created', {
        action: { label: 'View', onClick: () => navigate(`/tasks/${task.id}`) },
      });
      onClose();
    } catch (error) {
      const fields = firstFieldErrors(error);
      const [name, message] = Object.entries(fields)[0] ?? [];
      if (name && name in EMPTY_FORM && name !== 'status' && name !== 'user_id') {
        form.setError(name as keyof PreviewFormValues, { type: 'server', message });
      } else {
        setFailure("We couldn't create the task. Check your connection and try again.");
      }
    }
  });

  function openInEditor() {
    const state: DrawerState = { status: suggestion.status, prefill: form.getValues() };
    onClose();
    navigate('/tasks/new', { state });
  }

  const sourceLabel =
    parsed.source === 'claude'
      ? `Understood by Claude${parsed.model ? ` (${parsed.model})` : ''}`
      : 'Understood by the built-in rule-based parser';

  return (
    <Form {...form}>
      <form onSubmit={submit} noValidate className="flex flex-col gap-4">
        <div className="flex flex-col gap-3 rounded-lg border border-border bg-surface-muted/40 p-4">
          <div className="flex items-center justify-between gap-2">
            <h3 className="text-sm font-semibold">Here&apos;s what we understood</h3>
            <TooltipProvider>
              <Tooltip>
                <TooltipTrigger asChild>
                  <button type="button" className="rounded-sm" aria-label={sourceLabel}>
                    <SourceBadge source={parsed.source} />
                  </button>
                </TooltipTrigger>
                <TooltipContent>{sourceLabel}</TooltipContent>
              </Tooltip>
            </TooltipProvider>
          </div>

          {parsed.warnings && parsed.warnings.length > 0 && (
            <Alert tone="warning">
              <ul className="list-disc pl-4">
                {parsed.warnings.map((warning) => (
                  <li key={warning}>{warning}</li>
                ))}
              </ul>
            </Alert>
          )}
          {parsed.source === 'heuristic' && (
            <p className="text-xs text-muted-foreground">
              Claude isn&apos;t configured here, so a rule-based parser read your note. Check the details
              below.
            </p>
          )}

          <FormField
            control={form.control}
            name="title"
            render={({ field }) => (
              <FormItem>
                <FormLabel>Title</FormLabel>
                <FormControl>
                  <Input {...field} autoComplete="off" />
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
                <FormLabel optional>Description</FormLabel>
                <FormControl>
                  <Textarea {...field} rows={2} />
                </FormControl>
                <FormMessage />
              </FormItem>
            )}
          />
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <FormField
              control={form.control}
              name="priority"
              render={({ field }) => (
                <FormItem>
                  <FormLabel>Priority</FormLabel>
                  <Select value={field.value} onValueChange={field.onChange}>
                    <FormControl>
                      <SelectTrigger>
                        <SelectValue />
                      </SelectTrigger>
                    </FormControl>
                    <SelectContent>
                      {PRIORITIES.map((value) => (
                        <SelectItem key={value} value={value}>
                          {PRIORITY_LABELS[value]}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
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
          </div>
          <FormField
            control={form.control}
            name="due_date"
            render={({ field }) => (
              <FormItem>
                <FormLabel optional>Due date</FormLabel>
                <FormControl>
                  <Input {...field} type="date" />
                </FormControl>
                <FormMessage />
              </FormItem>
            )}
          />
        </div>

        {failure && <Alert tone="danger">{failure}</Alert>}
        <p className="text-xs text-muted-foreground">{privacyNote(status)}</p>

        <div className="flex flex-wrap justify-end gap-2">
          <Button variant="ghost" onClick={onBack} disabled={create.isPending}>
            Back
          </Button>
          <Button variant="outline" onClick={openInEditor} disabled={create.isPending}>
            Open in editor
          </Button>
          <Button type="submit" loading={create.isPending}>
            Create task
          </Button>
        </div>
      </form>
    </Form>
  );
}
