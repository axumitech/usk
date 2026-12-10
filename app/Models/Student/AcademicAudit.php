<?php

namespace App\Models\Student;

use App\Models\User;
use App\Modules\Identity\Application\Services\SecurityMonitor;
use App\Modules\Student\Application\Services\AuditChain;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Journal d'audit en ajout seul : chaque ligne est scellée dans la chaîne à l'insertion (AuditChain) ;
 * l'application refuse toute modification ou suppression, et la base les refuse aussi (déclencheurs).
 */
class AcademicAudit extends Model
{
    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    protected $table = 'academic_audits';

    protected $fillable = ['actor_id', 'action', 'entity_type', 'entity_id', 'reason', 'data'];

    protected $hidden = ['ip', 'user_agent', 'previous_hash', 'hash'];

    protected $casts = ['data' => 'array'];

    protected function performInsert(Builder $query)
    {
        return $this->getConnection()->transaction(function () use ($query) {
            AuditChain::sealNew($this);
            $inserted = parent::performInsert($query);
            if ($inserted) {
                AuditChain::advance($this);
                // Lot C : détection après validation de la transaction englobante (aucune alerte pour une opération annulée).
                $this->getConnection()->afterCommit(fn () => app(SecurityMonitor::class)->audited($this));
            }

            return $inserted;
        });
    }

    protected function performUpdate(Builder $query)
    {
        throw new LogicException('Le journal d’audit est en ajout seul : une ligne ne peut pas être modifiée.');
    }

    public function delete()
    {
        throw new LogicException('Le journal d’audit est en ajout seul : une ligne ne peut pas être supprimée.');
    }
}
