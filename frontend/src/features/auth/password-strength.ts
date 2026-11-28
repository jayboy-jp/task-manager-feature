/**
 * Advisory, library-free password strength estimate (docs/ux-spec.md 5.3). It never blocks
 * submission: the server policy (10-128 characters, a letter, a digit) is the only hard rule.
 */
export type StrengthLevel = 0 | 1 | 2 | 3 | 4;

export interface Strength {
  /** 0 = nothing typed yet, 1 = Weak ... 4 = Strong. Drives the four meter segments. */
  level: StrengthLevel;
  label: '' | 'Weak' | 'Fair' | 'Good' | 'Strong';
  /** A short, specific hint on how to improve, empty when there is nothing useful to say. */
  hint: string;
}

export interface StrengthContext {
  name?: string;
  email?: string;
}

const LABELS: Record<StrengthLevel, Strength['label']> = {
  0: '',
  1: 'Weak',
  2: 'Fair',
  3: 'Good',
  4: 'Strong',
};

// A deliberately small list of the passwords attackers try first; substring match on a normalised copy.
const COMMON = [
  'password',
  'passw0rd',
  'qwerty',
  'letmein',
  'welcome',
  'admin',
  'iloveyou',
  'monkey',
  'dragon',
  'football',
  'baseball',
  'abc123',
  '123456',
  '111111',
  'login',
  'master',
  'sunshine',
  'princess',
  'trustno1',
  'changeme',
];

const LEET: Record<string, string> = {
  '0': 'o',
  '1': 'l',
  '3': 'e',
  '4': 'a',
  '5': 's',
  '7': 't',
  '@': 'a',
  $: 's',
};

function normalise(value: string): string {
  return value
    .toLowerCase()
    .replace(/[013457@$]/g, (c) => LEET[c] ?? c)
    .replace(/\s+/g, '');
}

function characterClasses(value: string): number {
  return [/\p{Ll}/u, /\p{Lu}/u, /\d/, /[^\p{L}\d]/u].filter((re) => re.test(value)).length;
}

/** True when the password embeds a name or e-mail local-part token of three or more characters. */
function containsPersonalText(password: string, { name, email }: StrengthContext): boolean {
  const haystack = password.toLowerCase();
  const tokens = [
    ...(name ?? '').toLowerCase().split(/[^\p{L}\d]+/u),
    (email ?? '').split('@')[0]?.toLowerCase() ?? '',
  ]
    .map((t) => t.trim())
    .filter((t) => t.length >= 3);
  return tokens.some((t) => haystack.includes(t));
}

export function estimateStrength(password: string, context: StrengthContext = {}): Strength {
  if (password.length === 0) return { level: 0, label: '', hint: '' };

  let points = 0;
  if (password.length >= 10) points += 1;
  if (password.length >= 12) points += 1;
  if (password.length >= 16) points += 1;
  if (characterClasses(password) >= 3) points += 1;

  let hint = '';
  const common = COMMON.some((word) => normalise(password).includes(normalise(word)));
  if (common) {
    points = Math.min(points, 1) - 1;
    hint = 'Avoid common words and patterns.';
  } else if (containsPersonalText(password, context)) {
    points -= 1;
    hint = 'Avoid using your name or email.';
  } else if (password.length < 12) {
    hint = 'A longer password is stronger. Try a short phrase.';
  } else if (characterClasses(password) < 3) {
    hint = 'Mix in capitals, numbers or symbols.';
  }

  // A password the server would reject can never read as better than "Weak".
  const meetsPolicy = password.length >= 10 && /\p{L}/u.test(password) && /\d/.test(password);
  const clamped = Math.max(1, Math.min(4, points)) as StrengthLevel;
  const level: StrengthLevel = meetsPolicy ? clamped : 1;
  return { level, label: LABELS[level], hint };
}
