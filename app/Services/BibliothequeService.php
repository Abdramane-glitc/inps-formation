<?php

namespace App\Services;

use App\Exceptions\RegleMetierException;
use App\Models\Parametre;
use App\Models\Ressource;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * 24/12/2026 : bibliothèque numérique. La RH ajoute un document (brouillon), le publie, le modifie, remplace son
 * fichier (l'ancienne version est gardée, retirée), l'archive ou le supprime (récupérable). Chaque action est journalisée.
 */
class BibliothequeService
{
    /** Formats acceptés (extension => types MIME réels). */
    public const FORMATS = [
        'pdf' => ['application/pdf'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
        'odt' => ['application/vnd.oasis.opendocument.text', 'application/zip'],
        'ods' => ['application/vnd.oasis.opendocument.spreadsheet', 'application/zip'],
        'odp' => ['application/vnd.oasis.opendocument.presentation', 'application/zip'],
    ];

    public function __construct(private DocumentService $documents, private NotificationService $notifications) {}

    public static function tailleMaxMo(): int
    {
        return max(1, (int) Parametre::valeur('bibliotheque.taille_max_mo', 50));
    }

    public function creer(array $donnees, UploadedFile $fichier, User $u): Ressource
    {
        return DB::transaction(function () use ($donnees, $fichier, $u) {
            $r = new Ressource($donnees);
            $r->statut = 'brouillon';
            $r->cree_par = $u->id;
            $r->save();
            $this->attacherFichier($r, $fichier, $u);
            Audit::enregistrer('ressource.creation', $r, "Ajout du document « {$r->titre} » à la bibliothèque");

            return $r;
        });
    }

    /** Étape 3 : un responsable de structure propose un document ; la RH est prévenue et décide. */
    public function proposer(array $donnees, UploadedFile $fichier, User $u): Ressource
    {
        $r = DB::transaction(function () use ($donnees, $fichier, $u) {
            $r = new Ressource($donnees);
            $r->statut = 'proposee';
            $r->cree_par = $u->id;
            $r->propose_par = $u->id;
            $r->save();
            $this->attacherFichier($r, $fichier, $u);
            Audit::enregistrer('ressource.proposition', $r, "Proposition du document « {$r->titre} » pour la bibliothèque");

            return $r;
        });
        $this->notifications->notifierPermission('bibliotheque.gerer', 'bibliotheque', 'Document proposé pour la bibliothèque',
            "{$u->name} propose « {$r->titre} ». Vérifiez-le, puis publiez-le ou refusez-le.", route('bibliotheque.show', $r));

        return $r;
    }

    public function refuser(Ressource $r, string $motif, User $u): void
    {
        if ($r->statut !== 'proposee') {
            throw new RegleMetierException('Seul un document proposé, en attente, peut être refusé.');
        }
        $r->statut = 'refusee';
        $r->motif_refus = $motif;
        $r->refusee_le = now();
        $r->refusee_par = $u->id;
        $r->save();
        Audit::enregistrer('ressource.refus', $r, "Refus de la proposition « {$r->titre} » : {$motif}");
        if ($r->proposant) {
            $this->notifications->notifier($r->proposant, 'bibliotheque', 'Proposition de document refusée',
                "La RH n'a pas publié « {$r->titre} ». Motif : {$motif}", route('bibliotheque.show', $r));
        }
    }

    public function modifier(Ressource $r, array $donnees, ?UploadedFile $fichier, User $u): void
    {
        DB::transaction(function () use ($r, $donnees, $fichier, $u) {
            $r->fill($donnees)->save();
            if ($fichier) {
                $ancien = $r->document;
                $this->attacherFichier($r, $fichier, $u);
                $ancien?->delete(); // ancienne version gardée (retrait logique)
                Audit::enregistrer('ressource.nouvelle_version', $r, "Nouvelle version du fichier de « {$r->titre} »");
            }
            Audit::enregistrer('ressource.modification', $r, "Modification du document « {$r->titre} »");
        });
    }

    public function publier(Ressource $r, User $u): void
    {
        if (! $r->document_id) {
            throw new RegleMetierException('Ce document n\'a pas de fichier : ajoutez-le avant de le publier.');
        }
        $etaitProposee = $r->statut === 'proposee';
        $r->statut = 'publiee';
        $r->publiee_le ??= now();
        $r->publiee_par ??= $u->id;
        $r->save();
        Audit::enregistrer('ressource.publication', $r, "Publication de « {$r->titre} » dans la bibliothèque");
        if ($etaitProposee && $r->proposant) {
            $this->notifications->notifier($r->proposant, 'bibliotheque', 'Votre document est publié',
                "La RH a publié « {$r->titre} » dans la bibliothèque : tout le personnel peut le consulter.", route('bibliotheque.show', $r));
        }
    }

    public function archiver(Ressource $r): void
    {
        $r->statut = 'archivee';
        $r->save();
        Audit::enregistrer('ressource.archivage', $r, "Archivage de « {$r->titre} »");
    }

    public function supprimer(Ressource $r): void
    {
        $r->delete();
        Audit::enregistrer('ressource.suppression', $r, "Suppression de « {$r->titre} » (récupérable)");
    }

    public function restaurer(Ressource $r): void
    {
        $r->restore();
        Audit::enregistrer('ressource.restauration', $r, "Restauration de « {$r->titre} »");
    }

    private function attacherFichier(Ressource $r, UploadedFile $fichier, User $u): void
    {
        $doc = $this->documents->deposer($r, $fichier, ['titre' => $r->titre], $u, self::FORMATS, self::tailleMaxMo() * 1024);
        $r->document_id = $doc->id;
        $r->save();
    }
}
