import { fireEvent, render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useState } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import '../i18n';
import { Dialog } from './Dialog';
import { SidePanel } from './SidePanel';
import { useToast } from './toast';
import { ToastProvider } from './ToastProvider';

afterEach(() => {
  document.body.style.overflow = '';
});

function Harness({ modal, onClose = () => {}, outside = () => {} }: { modal: boolean; onClose?: () => void; outside?: () => void }) {
  const toast = useToast();
  return (
    <>
      <button type="button" onClick={outside}>
        Dehors
      </button>
      <SidePanel title="Carte" subtitle="Card" modal={modal} onClose={onClose}>
        <button type="button">Premier</button>
        <button type="button" onClick={() => toast({ message: 'Ajouté', action: { label: 'Annuler', onAction: () => {} } })}>
          Dernier
        </button>
      </SidePanel>
    </>
  );
}

function renderHarness(props: Parameters<typeof Harness>[0]) {
  return render(
    <ToastProvider>
      <Harness {...props} />
    </ToastProvider>,
  );
}

describe('Panneau latéral non modal', () => {
  it('is a non-modal dialog named by its title, takes the focus and leaves the page usable', async () => {
    document.body.style.overflow = 'scroll';
    const outside = vi.fn();
    renderHarness({ modal: false, outside });
    const user = userEvent.setup();

    const panel = screen.getByRole('dialog', { name: 'Carte' });
    expect(panel).toHaveAttribute('aria-modal', 'false');
    expect(panel).toContainElement(document.activeElement as HTMLElement);
    expect(document.body.style.overflow).toBe('scroll');

    await user.click(screen.getByRole('button', { name: 'Dehors' }));
    expect(outside).toHaveBeenCalledTimes(1);
  });

  it('closes with Escape from inside and with « Fermer »', async () => {
    const onClose = vi.fn();
    renderHarness({ modal: false, onClose });
    const user = userEvent.setup();

    await user.keyboard('{Escape}');
    expect(onClose).toHaveBeenCalledTimes(1);
    await user.click(screen.getByRole('button', { name: 'Fermer' }));
    expect(onClose).toHaveBeenCalledTimes(2);
  });

  it('does not trap Tab and sends notifications to the page region', async () => {
    renderHarness({ modal: false });
    const user = userEvent.setup();
    const panel = screen.getByRole('dialog');

    await user.click(within(panel).getByRole('button', { name: 'Dernier' }));
    expect(panel).not.toContainElement(screen.getByRole('status', { name: 'Notifications' }));
    await user.tab();
    expect(panel).not.toContainElement(document.activeElement as HTMLElement);
  });

  it('closes with Escape from the escapeScope region, not from elsewhere', async () => {
    const onClose = vi.fn();
    render(
      <>
        <div className="grid-area">
          <button type="button">Tuile</button>
        </div>
        <button type="button">Ailleurs</button>
        <SidePanel title="Carte" modal={false} onClose={onClose} escapeScope=".grid-area">
          <p>contenu</p>
        </SidePanel>
      </>,
    );
    const user = userEvent.setup();

    screen.getByRole('button', { name: 'Ailleurs' }).focus();
    await user.keyboard('{Escape}');
    expect(onClose).not.toHaveBeenCalled();
    screen.getByRole('button', { name: 'Tuile' }).focus();
    await user.keyboard('{Escape}');
    expect(onClose).toHaveBeenCalledTimes(1);
  });

  it('leaves Escape to a text field of the escapeScope region', async () => {
    const onClose = vi.fn();
    render(
      <>
        <div className="grid-area">
          <input type="search" aria-label="Recherche" />
        </div>
        <SidePanel title="Carte" modal={false} onClose={onClose} escapeScope=".grid-area">
          <p>contenu</p>
        </SidePanel>
      </>,
    );
    screen.getByRole('searchbox', { name: 'Recherche' }).focus();
    await userEvent.setup().keyboard('{Escape}');
    expect(onClose).not.toHaveBeenCalled();
  });

  it('leaves Escape to a text field inside the panel', async () => {
    const onClose = vi.fn();
    render(
      <SidePanel title="Carte" modal={false} onClose={onClose}>
        <input type="text" aria-label="Nom proposé" />
      </SidePanel>,
    );
    screen.getByRole('textbox', { name: 'Nom proposé' }).focus();
    await userEvent.setup().keyboard('{Escape}');
    expect(onClose).not.toHaveBeenCalled();
  });

  it('closes with Escape when the focus is lost on the page body', async () => {
    const onClose = vi.fn();
    render(
      <SidePanel title="Carte" modal={false} onClose={onClose}>
        <p>contenu</p>
      </SidePanel>,
    );
    (document.activeElement as HTMLElement).blur();
    await userEvent.setup().keyboard('{Escape}');
    expect(onClose).toHaveBeenCalledTimes(1);
  });

  it('suspended: out of the accessibility tree, inert, no Escape, and no focus taken when it comes back', async () => {
    const onClose = vi.fn();
    const { rerender } = render(
      <>
        <button type="button">Dehors</button>
        <SidePanel title="Carte" modal={false} onClose={onClose} suspended>
          <p>contenu</p>
        </SidePanel>
      </>,
    );
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    const panel = screen.getByRole('dialog', { hidden: true });
    expect(panel).toHaveAttribute('inert');
    expect(panel).not.toContainElement(document.activeElement as HTMLElement);
    (document.activeElement as HTMLElement).blur();
    await userEvent.setup().keyboard('{Escape}');
    expect(onClose).not.toHaveBeenCalled();

    const outside = screen.getByRole('button', { name: 'Dehors' });
    outside.focus();
    rerender(
      <>
        <button type="button">Dehors</button>
        <SidePanel title="Carte" modal={false} onClose={onClose}>
          <p>contenu</p>
        </SidePanel>
      </>,
    );
    expect(screen.getByRole('dialog')).toBe(panel);
    expect(panel).not.toHaveAttribute('inert');
    expect(outside).toHaveFocus();
  });

  it('a modal Dialog on top takes Escape for itself only', async () => {
    const panelClose = vi.fn();
    function Page() {
      const [open, setOpen] = useState(true);
      return (
        <>
          <SidePanel title="Carte" modal={false} onClose={panelClose}>
            <button type="button">Dans le panneau</button>
          </SidePanel>
          {open && (
            <Dialog title="Ajout rapide" onClose={() => setOpen(false)}>
              <p>saisie</p>
            </Dialog>
          )}
        </>
      );
    }
    render(<Page />);
    const user = userEvent.setup();

    // Focus left inside the panel while the modal is open: still not the panel's Escape.
    screen.getByRole('button', { name: 'Dans le panneau' }).focus();
    await user.keyboard('{Escape}');
    expect(panelClose).not.toHaveBeenCalled();

    screen.getByRole('dialog', { name: 'Ajout rapide' }).focus();
    await user.keyboard('{Escape}');
    expect(screen.queryByRole('dialog', { name: 'Ajout rapide' })).not.toBeInTheDocument();
    expect(panelClose).not.toHaveBeenCalled();
    expect(screen.getByRole('dialog', { name: 'Carte' })).toBeInTheDocument();
  });

  it('ignores an Escape already handled', () => {
    const onClose = vi.fn();
    render(
      <SidePanel title="Carte" modal={false} onClose={onClose}>
        <button type="button" onKeyDown={(event) => event.preventDefault()}>
          Gère Échap
        </button>
      </SidePanel>,
    );

    fireEvent.keyDown(screen.getByRole('button', { name: 'Gère Échap' }), { key: 'Escape' });
    expect(onClose).not.toHaveBeenCalled();
  });
});

describe('Panneau en surimpression', () => {
  it('en mode non modal, le panneau est en surimpression sans fond assombri', () => {
    const { container } = renderHarness({ modal: false });

    expect(screen.getByRole('dialog')).toHaveClass('side-panel--overlay');
    expect(container.querySelector('.side-panel-backdrop')).toBeNull();
    expect(document.body.style.overflow).toBe('');
  });

  it('starts under the top bar and reaches the top of the window once the bar has scrolled away', () => {
    const bar = document.body.appendChild(document.createElement('header'));
    bar.className = 'topnav';
    let bottom = 65;
    bar.getBoundingClientRect = () => ({ bottom }) as DOMRect;
    renderHarness({ modal: false });
    const panel = screen.getByRole('dialog');

    expect(panel.style.getPropertyValue('--panel-top')).toBe('65px');
    bottom = -200;
    fireEvent.scroll(window);
    expect(panel.style.getPropertyValue('--panel-top')).toBe('0px');
    bar.remove();
  });
});

describe('Tiroir modal', () => {
  it('is modal, keeps Tab inside, locks the page scroll and gives it back on unmount', async () => {
    document.body.style.overflow = 'scroll';
    const { unmount } = renderHarness({ modal: true });
    const user = userEvent.setup();
    const drawer = screen.getByRole('dialog', { name: 'Carte' });

    expect(drawer).toHaveAttribute('aria-modal', 'true');
    expect(document.body.style.overflow).toBe('hidden');
    for (let i = 0; i < 6; i += 1) {
      await user.tab();
      expect(drawer).toContainElement(document.activeElement as HTMLElement);
    }
    await user.tab({ shift: true });
    expect(drawer).toContainElement(document.activeElement as HTMLElement);

    unmount();
    expect(document.body.style.overflow).toBe('scroll');
  });

  it('closes with Escape', async () => {
    const onClose = vi.fn();
    renderHarness({ modal: true, onClose });
    await userEvent.setup().keyboard('{Escape}');
    expect(onClose).toHaveBeenCalledTimes(1);
  });

  it('shows notifications inside the drawer', async () => {
    renderHarness({ modal: true });
    const user = userEvent.setup();
    const drawer = screen.getByRole('dialog');

    await user.click(within(drawer).getByRole('button', { name: 'Dernier' }));
    expect(drawer).toContainElement(screen.getByRole('status', { name: 'Notifications' }));
  });

  it('closes when dragged down more than 80 px from the grip, not 40 px', () => {
    const onClose = vi.fn();
    const { container } = renderHarness({ modal: true, onClose });
    const grip = container.querySelector('.side-panel__grip') as HTMLElement;

    fireEvent.pointerDown(grip, { pointerId: 1, clientY: 300 });
    fireEvent.pointerMove(grip, { pointerId: 1, clientY: 340 });
    fireEvent.pointerUp(grip, { pointerId: 1, clientY: 340 });
    expect(onClose).not.toHaveBeenCalled();

    fireEvent.pointerDown(grip, { pointerId: 1, clientY: 300 });
    fireEvent.pointerMove(grip, { pointerId: 1, clientY: 400 });
    fireEvent.pointerUp(grip, { pointerId: 1, clientY: 400 });
    expect(onClose).toHaveBeenCalledTimes(1);
  });

  it('can also be dragged from its header', () => {
    const onClose = vi.fn();
    renderHarness({ modal: true, onClose });
    const heading = screen.getByRole('heading', { name: 'Carte' });

    fireEvent.pointerDown(heading, { pointerId: 1, clientY: 100 });
    fireEvent.pointerMove(heading, { pointerId: 1, clientY: 200 });
    fireEvent.pointerUp(heading, { pointerId: 1, clientY: 200 });
    expect(onClose).toHaveBeenCalledTimes(1);
  });

  it('switching to non-modal gives the page scroll back without losing the panel', () => {
    document.body.style.overflow = 'scroll';
    const { rerender } = render(
      <SidePanel title="Carte" modal onClose={() => {}}>
        <p>contenu</p>
      </SidePanel>,
    );
    const drawer = screen.getByRole('dialog');
    expect(document.body.style.overflow).toBe('hidden');

    rerender(
      <SidePanel title="Carte" modal={false} onClose={() => {}}>
        <p>contenu</p>
      </SidePanel>,
    );
    expect(screen.getByRole('dialog')).toBe(drawer);
    expect(drawer).toHaveAttribute('aria-modal', 'false');
    expect(document.body.style.overflow).toBe('scroll');
  });
});
