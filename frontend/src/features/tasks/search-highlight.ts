export interface TextPart {
  text: string;
  match: boolean;
}

/** Splits `text` around case-insensitive occurrences of `query` (literal, never a regex) for `<mark>` rendering. */
export function splitHighlight(text: string, query: string): TextPart[] {
  const needle = query.trim().toLowerCase();
  if (needle === '') return [{ text, match: false }];
  const haystack = text.toLowerCase();
  const parts: TextPart[] = [];
  let from = 0;
  for (let at = haystack.indexOf(needle); at !== -1; at = haystack.indexOf(needle, from)) {
    if (at > from) parts.push({ text: text.slice(from, at), match: false });
    parts.push({ text: text.slice(at, at + needle.length), match: true });
    from = at + needle.length;
  }
  if (from < text.length) parts.push({ text: text.slice(from), match: false });
  return parts;
}

/**
 * A one-line description preview. When the search term sits beyond the visible start, the window moves
 * so the match stays on screen ("... renew the passport before ...").
 */
export function snippet(text: string, query: string, max = 140): string {
  const flat = text.replace(/\s+/g, ' ').trim();
  if (flat.length <= max) return flat;
  const at = query.trim() === '' ? -1 : flat.toLowerCase().indexOf(query.trim().toLowerCase());
  if (at < max - 20) return `${flat.slice(0, max).trimEnd()}…`;
  const start = Math.max(0, at - 30);
  const end = Math.min(flat.length, start + max);
  return `…${flat.slice(start, end).trim()}${end < flat.length ? '…' : ''}`;
}
