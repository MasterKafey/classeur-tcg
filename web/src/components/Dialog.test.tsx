import { act, fireEvent, render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useState } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import '../i18n';
import { Dialog } from './Dialog';
import { useToast, TOAST_DURATION_MS } from './toast';
import { ToastProvider } from './ToastProvider';

afterEach(() => {
  vi.useRealTimers();
  document.body.style.overflow = '';
});

function Page({ undo = () => {} }: { undo?: () => void }) {
  const [open, setOpen] = useState(true);
  const toast = useToast();
  return (
    <>
      <button type="button" onClick={() => toast({ message: 'Ajouté', action: { label: 'Annuler', onAction: undo } })}>
        Notifier
      </button>
      {open && (
        <Dialog title="Fenêtre" onClose={() => setOpen(false)}>
          <button type="button" onClick={() => toast({ message: 'Ajouté', action: { label: 'Annuler', onAction: undo } })}>
            Ajouter
          </button>
        </Dialog>
      )}
    </>
  );
}

function renderPage(undo?: () => void) {
  return render(
    <ToastProvider>
      <Page undo={undo} />
    </ToastProvider>,
  );
}

describe('Fenêtre modale', () => {
  it('blocks the page scroll while open and restores it on close, nested dialogs included', () => {
    document.body.style.overflow = 'scroll';
    const outer = render(
      <Dialog title="Une" onClose={() => {}}>
        <p>a</p>
      </Dialog>,
    );
    expect(document.body.style.overflow).toBe('hidden');
    const inner = render(
      <Dialog title="Deux" onClose={() => {}}>
        <p>b</p>
      </Dialog>,
    );
    inner.unmount();
    expect(document.body.style.overflow).toBe('hidden');
    outer.unmount();
    expect(document.body.style.overflow).toBe('scroll');
  });

  it('shows notifications inside the open dialog so Tab reaches « Annuler »', async () => {
    const undo = vi.fn();
    renderPage(undo);
    const user = userEvent.setup();
    const dialog = screen.getByRole('dialog');

    await user.click(within(dialog).getByRole('button', { name: 'Ajouter' }));

    const region = within(dialog).getByRole('status', { name: 'Notifications' });
    expect(dialog).toContainElement(region);
    const cancel = within(region).getByRole('button', { name: 'Annuler' });
    await user.tab();
    expect(cancel).toHaveFocus();
    await user.keyboard('{Enter}');
    expect(undo).toHaveBeenCalledTimes(1);
    expect(screen.queryByText('Ajouté')).not.toBeInTheDocument();
    // Le focus reste dans la fenêtre, donc dans son piège.
    expect(dialog).toContainElement(document.activeElement as HTMLElement);
  });

  it('goes back to the page region once the dialog is closed', async () => {
    renderPage();
    const user = userEvent.setup();

    await user.click(screen.getByRole('button', { name: 'Ajouter' }));
    await user.click(screen.getByRole('button', { name: 'Fermer' }));

    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(screen.getByRole('status', { name: 'Notifications' })).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Notifier' }));
    expect(screen.getByRole('button', { name: 'Annuler' })).toBeInTheDocument();
  });
});

describe('Notifications', () => {
  function Shown() {
    const toast = useToast();
    return (
      <button type="button" onClick={() => toast({ message: 'Bonjour' })}>
        Notifier
      </button>
    );
  }

  function renderToast() {
    render(
      <ToastProvider>
        <Shown />
      </ToastProvider>,
    );
  }

  it('closes by itself after the delay', async () => {
    vi.useFakeTimers();
    renderToast();
    act(() => screen.getByRole('button', { name: 'Notifier' }).click());
    expect(screen.getByText('Bonjour')).toBeInTheDocument();

    await act(() => vi.advanceTimersByTimeAsync(TOAST_DURATION_MS));
    expect(screen.queryByText('Bonjour')).not.toBeInTheDocument();
  });

  it('is not closed while the pointer is over it, and gets its full delay back after', async () => {
    vi.useFakeTimers();
    renderToast();
    act(() => screen.getByRole('button', { name: 'Notifier' }).click());
    const region = screen.getByRole('status', { name: 'Notifications' });

    await act(() => vi.advanceTimersByTimeAsync(TOAST_DURATION_MS - 1000));
    fireEvent.mouseEnter(region);
    await act(() => vi.advanceTimersByTimeAsync(TOAST_DURATION_MS * 3));
    expect(screen.getByText('Bonjour')).toBeInTheDocument();

    fireEvent.mouseLeave(region);
    await act(() => vi.advanceTimersByTimeAsync(TOAST_DURATION_MS - 1));
    expect(screen.getByText('Bonjour')).toBeInTheDocument();
    await act(() => vi.advanceTimersByTimeAsync(1));
    expect(screen.queryByText('Bonjour')).not.toBeInTheDocument();
  });

  it('is not closed while focus is inside it', async () => {
    vi.useFakeTimers();
    renderToast();
    act(() => screen.getByRole('button', { name: 'Notifier' }).click());
    act(() => screen.getByRole('button', { name: 'Fermer la notification' }).focus());

    await act(() => vi.advanceTimersByTimeAsync(TOAST_DURATION_MS * 3));
    expect(screen.getByText('Bonjour')).toBeInTheDocument();

    act(() => screen.getByRole('button', { name: 'Fermer la notification' }).blur());
    await act(() => vi.advanceTimersByTimeAsync(TOAST_DURATION_MS));
    expect(screen.queryByText('Bonjour')).not.toBeInTheDocument();
  });

  it('closes a replacing notification even when the replaced one had the focus', async () => {
    vi.useFakeTimers();
    renderToast();
    act(() => screen.getByRole('button', { name: 'Notifier' }).click());
    act(() => screen.getByRole('button', { name: 'Fermer la notification' }).focus());
    // The focused element disappears with the replaced notification: no blur event reaches the region.
    act(() => screen.getByRole('button', { name: 'Notifier' }).click());

    await act(() => vi.advanceTimersByTimeAsync(TOAST_DURATION_MS));
    expect(screen.queryByText('Bonjour')).not.toBeInTheDocument();
  });
});
