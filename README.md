# Classeur

Site de gestion de collections de cartes multi-TCG : catalogue d'extensions et de versions, possessions par utilisateur, mouvements et cotes. Backend Symfony (architecture hexagonale), frontend React.

## Démarrage

Prérequis : Docker et Docker Compose.

```bash
cp .env.example .env   # optionnel : surcharger les ports
make up                # ou : docker compose up --build --wait
make test              # PHPUnit dans le conteneur php
```

| Service | URL / port |
| --- | --- |
| API (HTTPS) | https://localhost:8453 (santé : `/api/health`) |
| API (HTTP) | http://localhost:8090 |
| Mailpit (e-mails de dev) | http://localhost:8035 |
| PostgreSQL | `127.0.0.1:5452` |

Autres commandes : `make sh` (shell dans le conteneur), `make logs`, `make down`.

## Documentation

- [Glossaire](docs/glossaire.md)
- [ADR 0001 — Architecture hexagonale](docs/adr/0001-architecture-hexagonale.md)
- [Document de conception](docs/superpowers/specs/2026-12-19-classeur-multi-tcg-design.md)
