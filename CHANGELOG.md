# Journal de bord — Menso (Export démonstration GitHub)

## 2026-12-23 — Le projet prend le nom Menso
- **Renommage complet** : titres, code, README, dossiers, extension WordPress (`menso-manager`), thème (`menso-storefront`), favicons, logo et textes visibles passent sous le nom **Menso**.
- **Visuels refaits** : captures de la page de présentation (desktop et mobile), image du thème, vidéo et GIF du parcours régénérés sans l'ancien nom.
- **Base de données** : le fichier local devient `menso.db` ; pour une installation existante, renommer l'ancien fichier de base en `menso.db` avant de relancer.
- **Tests** : suite complète relancée après renommage, 46/46.

## 2026-12-16 — Préparation Scénario C (Démonstration GitHub / Portfolio)
- **Audit & nettoyage** : réduction de 13,3 Go (24 257 fichiers incluant sauvegardes locales et outillage IA) à un export propre d'environ 39 Mo (~365 fichiers) sans toucher au dossier original.
- **Hygiène dépôt** : ajout de `.gitignore`, `.env.example` (mode démo par défaut, Stripe et SMTP désactivés), `LICENSE` (GPL-2.0-or-later) et anonymisation de toute référence IP/chemin local.
- **Sécurité & tests** : exécution vérifiée de la suite complète (`46/46` tests passants incluant CSP, RLS, anti-SSRF, protection IP/appairage, multi-TVA, clôture SHA-256 et Mode 86).
- **Preuve bout-en-bout** : captures d'écran réelles des interfaces (Borne, Caisse POS, Cuisine KDS, Studio Menus 4K, Retrait) dans `docs/screenshots/` et guide reproductible dans `docs/demo-bout-en-bout.md`.
- **Documentation & honnêteté** : réécriture complète de `README.md`, création de `docs/audit-avant-github.md`, `docs/architecture.md`, `docs/decisions-et-limites.md` et `docs/securite-et-licences.md`, avec mention explicite du statut (0 client, non certifié NF525).
- **Landing page de démonstration** : refonte en page portfolio honnête (retrait du témoignage anonyme et des formulaires commerciaux, calculateur transparent avec hypothèses prudentes, bloc « Ce qui fonctionne / Limites », captures réelles du produit).
