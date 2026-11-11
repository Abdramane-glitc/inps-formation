{{-- Présentation officielle de l'INPS (10/11/2026), commune aux attestations et aux convocations, d'après les modèles fournis :
     styles, logo officiel en filigrane, en-tête de l'Institut à gauche et de la République à droite.
     Variables : $institution (ExportService::institution) et $dateDocument (date imprimée « Bamako, le … »). --}}
<style>
    body { font-family: 'DejaVu Serif', serif; color: #000; }
    .filigrane { position: fixed; top: 55mm; left: 0; right: 0; text-align: center; }
    .filigrane img { width: 150mm; opacity: 0.12; }
    .entetes td { border: none; padding: 0; vertical-align: top; font-size: 8.5pt; font-weight: bold; text-align: center; line-height: 1.35; }
    .etoiles { letter-spacing: 2px; font-weight: normal; }
    .titre { text-align: center; margin: 18mm 0 10mm; }
    .titre span { font-size: 22pt; font-weight: bold; text-decoration: underline; letter-spacing: 1px; }
    .texte { font-size: 12pt; line-height: 1.8; text-align: justify; margin: 0 0 6mm; }
    .signature { margin-top: 12mm; margin-left: 50%; text-align: center; font-size: 11pt; font-weight: bold; line-height: 1.5; }
    .controle { position: fixed; bottom: -4mm; left: 0; right: 0; font-family: 'DejaVu Sans', sans-serif; font-size: 7pt; color: #555; text-align: center; }
</style>
