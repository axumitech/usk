<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Les fichiers privés sont partagés avec le groupe du serveur web : le site (www-data) doit pouvoir écrire
 * dans un dossier créé par un worker ou une commande (deploy), et la sauvegarde lire ce que le site a déposé.
 * En prod, un dossier en 750 créé par deploy empêchait l'envoi d'un justificatif de paiement.
 */
final class PrivateStoragePermissionsTest extends TestCase
{
    public function test_private_files_are_shared_with_the_group_but_closed_to_others(): void
    {
        foreach (['local', 'private'] as $disk) {
            $root = storage_path('framework/testing/permissions-'.$disk.'-'.uniqid());
            config(['filesystems.disks.'.$disk.'.root' => $root]);
            Storage::forgetDisk($disk);

            try {
                Storage::disk($disk)->put('enrollments/42/piece.pdf', 'contenu', 'private');

                $this->assertSame('660', $this->mode($root.'/enrollments/42/piece.pdf'), "Fichier du disque $disk");
                $this->assertSame('770', $this->mode($root.'/enrollments/42'), "Dossier du disque $disk");
            } finally {
                File::deleteDirectory($root);
                Storage::forgetDisk($disk);
            }
        }
    }

    private function mode(string $path): string
    {
        clearstatcache();

        return substr(sprintf('%o', fileperms($path)), -3);
    }
}
