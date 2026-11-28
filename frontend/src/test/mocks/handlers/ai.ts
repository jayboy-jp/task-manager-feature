import { http } from 'msw';
import type { TaskCategory, TaskPriority } from '@/lib/types';
import { currentUser, envelope, problem, type MockUser } from '../db';

/**
 * Mock of the AI endpoints: a small rule engine standing in for the server's heuristic provider
 * (`provider: "heuristic"`), plus the documented quota of 30 AI calls per user and hour.
 */
export const AI_CALLS_PER_HOUR = 30;
const calls = new WeakMap<MockUser, number>();

const WEEKDAYS = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];

const PRIORITY_RULES: [RegExp, TaskPriority][] = [
  [/\b(urgent|asap|immediately|right away|emergency)\b/i, 'urgent'],
  [/\b(high priority|important|critical|deadline)\b/i, 'high'],
  [/\b(low priority|whenever|someday|no rush)\b/i, 'low'],
];

const CATEGORY_RULES: [RegExp, TaskCategory][] = [
  [/\b(dentist|doctor|gym|workout|medicine|checkup)\b/i, 'health'],
  [/\b(bill|invoice|tax|rent|insurance|bank|salary)\b/i, 'finance'],
  [/\b(exam|homework|study|assignment|course|lecture)\b/i, 'study'],
  [/\b(report|meeting|client|presentation|standup|deploy)\b/i, 'work'],
  [/\b(groceries|laundry|clean|repair|garden)\b/i, 'home'],
  [/\b(birthday|call mom|call dad|friend|trip|passport)\b/i, 'personal'],
];

function localToday(): string {
  const now = new Date();
  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
}

function addDays(day: string, days: number): string {
  const [y = 0, m = 1, d = 1] = day.split('-').map(Number);
  const date = new Date(y, m - 1, d + days);
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}

function weekdayIndex(day: string): number {
  const [y = 0, m = 1, d = 1] = day.split('-').map(Number);
  return new Date(y, m - 1, d).getDay();
}

/** Resolves the first date phrase in `text` against `today`, and returns the text with that phrase removed. */
function extractDue(text: string, today: string): { due: string | null; rest: string } {
  const patterns: [RegExp, (match: RegExpMatchArray) => string][] = [
    [/\b(?:by |on |due )?tomorrow\b/i, () => addDays(today, 1)],
    [/\b(?:by |on |due )?today\b/i, () => today],
    [/\bin (\d{1,3}) days?\b/i, (m) => addDays(today, Number(m[1]))],
    [
      /\b(?:by |on |due )?(?:next )?(sunday|monday|tuesday|wednesday|thursday|friday|saturday)\b/i,
      (m) => {
        const target = WEEKDAYS.indexOf((m[1] ?? '').toLowerCase());
        // The next such weekday after today (a week ahead when today is that day).
        const ahead = (target - weekdayIndex(today) + 7) % 7;
        return addDays(today, ahead === 0 ? 7 : ahead);
      },
    ],
  ];
  for (const [pattern, resolve] of patterns) {
    const match = text.match(pattern);
    if (match) return { due: resolve(match), rest: text.replace(pattern, ' ') };
  }
  return { due: null, rest: text };
}

export function guessAttributes(text: string): { priority: TaskPriority; category: TaskCategory | null } {
  const priority = PRIORITY_RULES.find(([pattern]) => pattern.test(text))?.[1] ?? 'medium';
  const category = CATEGORY_RULES.find(([pattern]) => pattern.test(text))?.[1] ?? null;
  return { priority, category };
}

export function parseText(text: string, today: string) {
  const { due, rest } = extractDue(text, today);
  const { priority, category } = guessAttributes(text);
  const title = rest
    .replace(/[,;]?\s*\b(it is |it's |is )?(urgent|asap|high priority|low priority)\b/gi, ' ')
    .replace(/\s+/g, ' ')
    .replace(/^[\s,;.-]+|[\s,;.-]+$/g, '');
  return {
    title: title.charAt(0).toUpperCase() + title.slice(1),
    description: null,
    priority,
    category,
    due_date: due,
    status: 'todo' as const,
  };
}

/** Counts one AI call for the viewer; returns the 429 response once the hourly quota is used up. */
function quota(viewer: MockUser) {
  const used = (calls.get(viewer) ?? 0) + 1;
  calls.set(viewer, used);
  return used > AI_CALLS_PER_HOUR
    ? problem(429, 'too_many_requests', 'AI request limit reached.', undefined, { 'Retry-After': '1800' })
    : null;
}

const invalid = (fields: Record<string, string[]>) =>
  problem(422, 'validation_failed', 'The request body failed validation.', fields);

export const aiHandlers = [
  http.get('/api/ai/status', ({ request }) => {
    if (!currentUser(request)) return problem(401, 'token_missing', 'Authentication required.');
    return envelope({ enabled: true, provider: 'heuristic', model: null });
  }),

  http.post('/api/ai/parse-task', async ({ request }) => {
    const viewer = currentUser(request);
    if (!viewer) return problem(401, 'token_missing', 'Authentication required.');
    const limited = quota(viewer);
    if (limited) return limited;

    const body = (await request.json().catch(() => ({}))) as { text?: unknown; today?: unknown };
    const text = typeof body.text === 'string' ? body.text.trim() : '';
    if (text.length < 1 || text.length > 2000)
      return invalid({ text: ['Text must be between 1 and 2000 characters.'] });
    const today =
      typeof body.today === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(body.today) ? body.today : localToday();
    const suggestion = parseText(text, today);
    if (suggestion.title.replace(/[^\p{L}\p{N}]/gu, '').length < 2) {
      return invalid({ text: ["We couldn't find a task in that text."] });
    }
    return envelope({ suggestion, source: 'heuristic' });
  }),

  http.post('/api/ai/suggest', async ({ request }) => {
    const viewer = currentUser(request);
    if (!viewer) return problem(401, 'token_missing', 'Authentication required.');
    const limited = quota(viewer);
    if (limited) return limited;

    const body = (await request.json().catch(() => ({}))) as { title?: unknown; description?: unknown };
    const title = typeof body.title === 'string' ? body.title.trim() : '';
    if (title.length < 1 || title.length > 200)
      return invalid({ title: ['Title must be between 1 and 200 characters.'] });
    const description = typeof body.description === 'string' ? body.description : '';
    const { priority, category } = guessAttributes(`${title} ${description}`);
    return envelope({
      priority,
      category,
      rationale: category
        ? `The wording points to ${category} and a ${priority} priority.`
        : `Nothing in the wording points to a category, so ${priority} priority is the safe default.`,
      source: 'heuristic',
    });
  }),
];
