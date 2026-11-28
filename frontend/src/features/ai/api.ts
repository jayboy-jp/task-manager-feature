import { useMutation, useQuery } from '@tanstack/react-query';
import { api } from '@/lib/api-client';
import type { TaskCategory, TaskPriority, TaskStatus } from '@/lib/types';

export type AiProvider = 'claude' | 'heuristic';

export interface AiStatus {
  enabled: boolean;
  provider: AiProvider;
  model: string | null;
}

export interface TaskSuggestion {
  title: string;
  description: string | null;
  priority: TaskPriority;
  category: TaskCategory | null;
  due_date: string | null;
  status: TaskStatus;
}

export interface ParsedTask {
  suggestion: TaskSuggestion;
  source: AiProvider;
  model?: string;
  warnings?: string[];
}

export interface AttributeSuggestion {
  priority: TaskPriority;
  category: TaskCategory | null;
  rationale: string;
  source: AiProvider;
  model?: string;
}

export function useAiStatus(enabled = true) {
  return useQuery({
    queryKey: ['ai', 'status'],
    enabled,
    staleTime: 5 * 60_000,
    queryFn: async ({ signal }) => (await api.get<AiStatus>('/ai/status', { signal })).data,
  });
}

/** Today as YYYY-MM-DD in the browser's time zone, so "next Friday" resolves where the user is. */
export function localToday(now: Date = new Date()): string {
  const y = now.getFullYear();
  const m = String(now.getMonth() + 1).padStart(2, '0');
  const d = String(now.getDate()).padStart(2, '0');
  return `${y}-${m}-${d}`;
}

export function browserTimeZone(): string {
  return Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';
}

export function useParseTask() {
  return useMutation({
    mutationFn: async ({ text, signal }: { text: string; signal?: AbortSignal }) =>
      (
        await api.post<ParsedTask>(
          '/ai/parse-task',
          { text, today: localToday(), timezone: browserTimeZone() },
          { signal },
        )
      ).data,
  });
}

export function useSuggestAttributes() {
  return useMutation({
    mutationFn: async (input: { title: string; description?: string | null }) =>
      (await api.post<AttributeSuggestion>('/ai/suggest', input)).data,
  });
}
