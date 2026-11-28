import { describe, expect, it } from 'vitest';
import { estimateStrength } from '../password-strength';

describe('estimateStrength', () => {
  it('reports nothing for an empty password', () => {
    expect(estimateStrength('')).toEqual({ level: 0, label: '', hint: '' });
  });

  it('never rates a password the server would reject above Weak', () => {
    expect(estimateStrength('Ab1!').label).toBe('Weak');
    expect(estimateStrength('onlyletterslongenough').label).toBe('Weak');
    expect(estimateStrength('1234567890123456').label).toBe('Weak');
  });

  it('rewards length and character variety', () => {
    expect(estimateStrength('kitchen7table').level).toBe(2);
    expect(estimateStrength('Kitchen7Table!').level).toBe(3);
    expect(estimateStrength('correct-Horse-battery-9-staple').label).toBe('Strong');
  });

  it('penalises common passwords even with leetspeak', () => {
    const result = estimateStrength('P@ssw0rd2024!');
    expect(result.label).toBe('Weak');
    expect(result.hint).toMatch(/common/i);
  });

  it('penalises text taken from the name or email', () => {
    const plain = estimateStrength('Zebra-orchid-7421!');
    const personal = estimateStrength('Zebra-orchid-7421!', { name: 'Orchid Smith' });
    expect(personal.level).toBeLessThan(plain.level);
    expect(personal.hint).toMatch(/name or email/i);
    expect(estimateStrength('Zebra-orchid-7421!', { email: 'zebra@example.com' }).level).toBeLessThan(
      plain.level,
    );
  });
});
