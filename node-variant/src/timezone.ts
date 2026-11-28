const ZONE_PATTERN = /^[A-Za-z0-9_+\-/]{1,64}$/;

/** The viewer's IANA zone from X-Timezone. An unknown or malformed value silently means UTC, like the PHP API. */
export function resolveTimeZone(header: string | undefined): string {
  if (header === undefined || !ZONE_PATTERN.test(header)) return 'UTC';
  try {
    new Intl.DateTimeFormat('en-CA', { timeZone: header });
    return header;
  } catch {
    return 'UTC';
  }
}

/** Today's calendar date ('YYYY-MM-DD') in the given zone. */
export function todayIn(timeZone: string, now: Date): string {
  const parts = new Intl.DateTimeFormat('en-CA', { timeZone, year: 'numeric', month: '2-digit', day: '2-digit' }).formatToParts(now);
  const get = (type: string): string => parts.find((p) => p.type === type)?.value ?? '';
  return `${get('year')}-${get('month')}-${get('day')}`;
}

/** Adds whole days to a 'YYYY-MM-DD' date (pure calendar arithmetic, no time zone involved). */
export function addDays(isoDate: string, days: number): string {
  const d = new Date(`${isoDate}T00:00:00Z`);
  d.setUTCDate(d.getUTCDate() + days);
  return d.toISOString().slice(0, 10);
}
