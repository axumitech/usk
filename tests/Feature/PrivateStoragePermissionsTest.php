<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Les fichiers privés doivent rester lisibles par le groupe du serveur web : sinon les sauvegardes
 * (lancées par l'utilisateur de déploiement) et les workers ne lisent pas ce que le site a déposé.
 */
final class PrivateStoragePermissionsTest extends TestCase
{
    public function test_private_files_are_group_readable_but_closed_to_others(): void
    {
        foreach (['local', 'private'] as $disk) {
            $root = storage_path('framework/testing/permissions-'.$disk.'-'.uniqid());
            config(['filesystems.disks.'.$disk.'.root' => $root]);
            Storage::forgetDisk($disk);

            try {
                Storage::disk($disk)->put('enrollments/42/piece.pdf', 'contenu', 'private');

                $this->assertSame('640', $this->mode($root.'/enrollments/42/piece.pdf'), "Fichier du disque $disk");
                $this->assertSame('750', $this->mode($root.'/enrollments/42'), "Dossier du disque $disk");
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
