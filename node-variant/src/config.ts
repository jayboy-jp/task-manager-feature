import { z } from 'zod';

/** Reported by GET /api/health. */
export const VERSION = '1.0.0';

const envSchema = z.object({
  NODE_ENV: z.enum(['development', 'test', 'production']).default('production'),
  PORT: z.coerce.number().int().min(1).max(65535).default(3001),
  LOG_LEVEL: z.enum(['debug', 'info', 'warn', 'error', 'silent']).default('info'),
  DATABASE_URL: z.string().min(1, 'DATABASE_URL is required'),
  // The PHP API signs with the same secret. A short secret is rejected so a typo cannot weaken the tokens.
  JWT_SECRET: z.string().min(32, 'JWT_SECRET must be at least 32 characters and equal the PHP API value'),
  JWT_ISSUER: z.string().min(1).default('task-manager-api'),
  JWT_AUDIENCE: z.string().min(1).default('task-manager-web'),
  PG_POOL_MAX: z.coerce.number().int().min(1).max(100).default(10),
});

export type Config = z.infer<typeof envSchema>;

/** Validates the environment once at start-up and fails fast with one readable message per problem. */
export function loadConfig(env: NodeJS.ProcessEnv = process.env): Config {
  const parsed = envSchema.safeParse(env);
  if (!parsed.success) {
    const problems = parsed.error.issues.map((i) => `${i.path.join('.')}: ${i.message}`).join('; ');
    throw new Error(`Invalid configuration: ${problems}`);
  }
  return parsed.data;
}
