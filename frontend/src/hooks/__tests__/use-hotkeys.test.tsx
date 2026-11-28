import { fireEvent, render } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useHotkeys } from '@/hooks/use-hotkeys';

function Harness({ onN, onGD, onSave }: { onN: () => void; onGD: () => void; onSave: () => void }) {
  useHotkeys({ n: onN, 'g d': onGD, 'mod+enter': onSave });
  return <input aria-label="field" />;
}

describe('useHotkeys', () => {
  it('fires single keys and two-key sequences', async () => {
    const onN = vi.fn();
    const onGD = vi.fn();
    render(<Harness onN={onN} onGD={onGD} onSave={vi.fn()} />);
    await userEvent.keyboard('n');
    await userEvent.keyboard('gd');
    expect(onN).toHaveBeenCalledOnce();
    expect(onGD).toHaveBeenCalledOnce();
  });

  it('ignores single keys while typing in a field, but mod+enter still works there', async () => {
    const onN = vi.fn();
    const onSave = vi.fn();
    const { getByLabelText } = render(<Harness onN={onN} onGD={vi.fn()} onSave={onSave} />);
    await userEvent.click(getByLabelText('field'));
    await userEvent.keyboard('n');
    fireEvent.keyDown(getByLabelText('field'), { key: 'Enter', ctrlKey: true });
    expect(onN).not.toHaveBeenCalled();
    expect(onSave).toHaveBeenCalledOnce();
  });

  it('never hijacks browser shortcuts (Ctrl/Meta + key)', async () => {
    const onN = vi.fn();
    render(<Harness onN={onN} onGD={vi.fn()} onSave={vi.fn()} />);
    await userEvent.keyboard('{Control>}n{/Control}');
    expect(onN).not.toHaveBeenCalled();
  });

  it('is silent while a dialog is open and when the user turned shortcuts off', async () => {
    const onN = vi.fn();
    const { rerender } = render(<Harness onN={onN} onGD={vi.fn()} onSave={vi.fn()} />);
    const dialog = document.createElement('div');
    dialog.setAttribute('role', 'dialog');
    document.body.appendChild(dialog);
    await userEvent.keyboard('n');
    dialog.remove();
    expect(onN).not.toHaveBeenCalled();

    localStorage.setItem('tf-shortcuts', 'off');
    const { setShortcutsEnabled } = await import('@/hooks/use-hotkeys');
    setShortcutsEnabled(false);
    rerender(<Harness onN={onN} onGD={vi.fn()} onSave={vi.fn()} />);
    await userEvent.keyboard('n');
    expect(onN).not.toHaveBeenCalled();
    setShortcutsEnabled(true);
  });
});
