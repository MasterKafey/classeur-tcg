import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router-dom';
import { describe, expect, it, vi } from 'vitest';
import '../../i18n';
import type { FollowedSet, SetProgress } from '../../api/types';
import { SetTile, SetTilesSkeleton } from './SetTile';

const SET: FollowedSet = {
  id: '0197c4e0-0000-7000-8000-000000000001',
  game: 'yugioh',
  code: 'DEMO1',
  name: 'Brumes du Marais',
  releaseDate: '2026-01-16',
  declaredCardCount: 40,
  status: 'ready',
  regionalCodes: {},
  region: null,
  followedAt: '2026-12-19T10:00:00+00:00',
  cover: [
    { imageUrl: '/api/catalog/images/a.jpg', rarity: 'SR', number: '001' },
    { imageUrl: '/api/catalog/images/b.jpg', rarity: 'R', number: '002' },
    { imageUrl: '/api/catalog/images/c.jpg', rarity: 'C', number: '003' },
  ],
};

function progress(ownedCards: number, cardCount: number): SetProgress {
  return { setId: SET.id, ownedCards, cardCount, copies: ownedCards } as SetProgress;
}

function setup(props: Partial<Parameters<typeof SetTile>[0]> = {}) {
  const onUnfollow = vi.fn();
  const view = render(
    <MemoryRouter>
      <ul>
        <SetTile
          set={SET}
          gameName="Yu-Gi-Oh!"
          progress={progress(12, 40)}
          busy={false}
          working={false}
          unfollowBlocked={false}
          onUnfollow={onUnfollow}
          {...props}
        />
      </ul>
    </MemoryRouter>,
  );
  return { ...view, onUnfollow };
}

describe('SetTile', () => {
  it('cover de 3 : trois images décoratives dans un éventail à trois', () => {
    const { container } = setup();
    const images = container.querySelectorAll('.card-fan--3 img');
    expect(images).toHaveLength(3);
    images.forEach((img) => expect(img).toHaveAttribute('alt', ''));
  });

  it('cover vide : trois dos, aucune image', () => {
    const { container } = setup({ set: { ...SET, cover: [] } });
    expect(container.querySelectorAll('.card-back')).toHaveLength(3);
    expect(container.querySelector('img')).toBeNull();
  });

  it('lien, code, nom et jeu', () => {
    const { container } = setup();
    const link = screen.getByRole('link', { name: /DEMO1/ });
    expect(link).toHaveAccessibleName(/Brumes du Marais/);
    expect(link).toHaveAttribute('href', `/extensions/${SET.id}`);
    expect(container.querySelector('.set-row__code')).toHaveTextContent('DEMO1');
    expect(screen.getByText('Yu-Gi-Oh!')).toBeInTheDocument();
  });

  it('code français à côté du code quand il diffère', () => {
    const { container } = setup({ set: { ...SET, code: 'LOB', regionalCodes: { fr: 'LDD' } } });
    expect(container.querySelector('.set-row__code')).toHaveTextContent('LOB · LDD');
    expect(screen.getByRole('link', { name: /LOB.*LDD/ })).toBeInTheDocument();
  });

  it('progression : texte et largeur de la barre', () => {
    const { container } = setup();
    expect(screen.getByText('12 / 40')).toBeInTheDocument();
    expect(container.querySelector('.set-tile__fill')).toHaveStyle({ width: '30%' });
  });

  it('sans progression : pas de barre, place réservée', () => {
    const { container } = setup({ progress: undefined });
    expect(container.querySelector('.set-tile__fill')).toBeNull();
    expect(container.querySelector('.set-tile__progress')).not.toBeNull();
  });

  it('statut : étapes en synchronisation, badge Prête sinon', () => {
    const { container, unmount } = setup({ set: { ...SET, status: 'syncing' } });
    expect(container.querySelector('.set-progress__steps')).not.toBeNull();
    unmount();
    setup();
    expect(screen.getByText('Prête')).toBeInTheDocument();
  });

  it('bouton hors du lien, accessible au clavier, désactivable', async () => {
    const user = userEvent.setup();
    const { onUnfollow, unmount } = setup();
    const link = screen.getByRole('link', { name: /DEMO1/ });
    const button = screen.getByRole('button', { name: 'Ne plus suivre' });
    expect(link).not.toContainElement(button);
    await user.tab();
    expect(link).toHaveFocus();
    await user.tab();
    expect(button).toHaveFocus();
    await user.click(button);
    expect(onUnfollow).toHaveBeenCalledWith(SET);
    unmount();
    setup({ unfollowBlocked: true });
    expect(screen.getByRole('button', { name: 'Ne plus suivre' })).toBeDisabled();
  });
});

describe('SetTile en lecture seule', () => {
  it('mène à l’adresse donnée et n’a pas de bouton « Ne plus suivre » sans onUnfollow', () => {
    render(
      <MemoryRouter>
        <ul>
          <SetTile set={SET} gameName={undefined} progress={{ ownedCards: 2, cardCount: 12 }} to="/u/jean/abc" />
        </ul>
      </MemoryRouter>,
    );
    expect(screen.getByRole('link', { name: /DEMO1/ })).toHaveAttribute('href', '/u/jean/abc');
    expect(screen.queryByRole('button', { name: 'Ne plus suivre' })).toBeNull();
    expect(screen.getByText('2 / 12')).toBeInTheDocument();
  });
});

describe('SetTilesSkeleton', () => {
  it('renders three decorative tile silhouettes', () => {
    const { container } = render(<SetTilesSkeleton />);

    const list = container.querySelector('ul.set-tiles-skeleton');
    expect(list).toHaveAttribute('aria-hidden', 'true');
    expect(container.querySelectorAll('li.set-tile')).toHaveLength(3);
  });
});
