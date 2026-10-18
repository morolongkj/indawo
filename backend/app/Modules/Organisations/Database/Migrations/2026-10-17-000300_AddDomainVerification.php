<?php

namespace App\Modules\Organisations\Database\Migrations;

use App\Core\Database\Migration;

/** DNS ownership verification for custom domains. */
class AddDomainVerification extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('tenant_domains', [
            'status'             => $this->string(20, false, 'pending'),
            'verification_token' => $this->string(64, true),
            'last_checked_at'    => $this->datetime(true),
            'failure_reason'     => $this->string(255, true),
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('tenant_domains', ['status', 'verification_token', 'last_checked_at', 'failure_reason']);
    }
}
