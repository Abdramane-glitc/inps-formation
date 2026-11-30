@include('errors.gabarit', ['code' => 429, 'titre' => 'Trop de tentatives',
    'textes' => ['Par sécurité, l\'application bloque un moment après plusieurs essais rapprochés.', 'Patientez une minute, puis réessayez. Mot de passe oublié ou mot de passe provisoire perdu : demandez-en un nouveau au service informatique.'],
    'lien' => url('/connexion'), 'libelleLien' => 'Retour à la connexion'])
