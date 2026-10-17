<?php

namespace App\Database\Migrations;

use App\Core\Database\Migration;

class CreateSubscriptionTables extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            ...$this->idColumn(),
            'code'                     => $this->string(50),
            'name'                     => $this->string(100),
            'description'              => $this->text(),
            'price_monthly'            => $this->decimal(),
            'price_yearly'             => $this->decimal(),
            'currency'                 => $this->string(3, false, 'USD'),
            'trial_days'               => $this->int(false, 14),
            // NULL = unlimited
            'max_users'                => $this->int(),
            'max_branches'             => $this->int(),
            'max_storage_mb'           => $this->int(),
            'max_monthly_transactions' => $this->int(),
            'is_public'                => $this->bool(true),
            'is_active'                => $this->bool(true),
            'sort_order'               => $this->int(false, 0),
            ...$this->timestamps(true),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('code');
        $this->createTable('subscription_plans');

        $this->forge->addField([
            ...$this->idColumn(),
            'plan_id'    => $this->uuid(),
            'module_key' => $this->string(64),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['plan_id', 'module_key']);
        $this->forge->addForeignKey('plan_id', 'subscription_plans', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('module_key', 'modules', 'module_key', 'CASCADE', 'CASCADE');
        $this->createTable('subscription_plan_modules');

        $this->forge->addField([
            ...$this->idColumn(),
            'plan_id'     => $this->uuid(),
            'feature_key' => $this->string(64),
            'enabled'     => $this->bool(true),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['plan_id', 'feature_key']);
        $this->forge->addForeignKey('plan_id', 'subscription_plans', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('feature_key', 'features', 'feature_key', 'CASCADE', 'CASCADE');
        $this->createTable('subscription_plan_features');

        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'plan_id'            => $this->uuid(),
            'status'             => $this->string(20, false, 'trialing'), // trialing|active|past_due|cancelled|expired
            'billing_cycle'      => $this->string(10, false, 'monthly'),
            'starts_at'          => $this->datetime(),
            'trial_ends_at'      => $this->datetime(),
            'current_period_end' => $this->datetime(),
            'ends_at'            => $this->datetime(),
            'cancelled_at'       => $this->datetime(),
            'limit_overrides'    => $this->json(),
            'notes'              => $this->text(),
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'status']);
        $this->forge->addKey('plan_id');
        $this->tenantForeignKey();
        $this->forge->addForeignKey('plan_id', 'subscription_plans', 'id', 'RESTRICT', 'CASCADE');
        $this->createTable('tenant_subscriptions');

        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'module_key'    => $this->string(64),
            'enabled'       => $this->bool(),
            'plan_override' => $this->bool(), // granted by super admin outside the plan
            'enabled_at'    => $this->datetime(),
            'disabled_at'   => $this->datetime(),
            'configuration' => $this->json(),
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'module_key']);
        $this->tenantForeignKey();
        $this->createTable('tenant_modules');

        $this->forge->addField([
            ...$this->idColumn(),
            ...$this->tenantColumn(),
            'feature_key'   => $this->string(64),
            'enabled'       => $this->bool(),
            'configuration' => $this->json(),
            ...$this->timestamps(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'feature_key']);
        $this->tenantForeignKey();
        $this->createTable('tenant_features');
    }

    public function down(): void
    {
        foreach (['tenant_features', 'tenant_modules', 'tenant_subscriptions', 'subscription_plan_features', 'subscription_plan_modules', 'subscription_plans'] as $table) {
            $this->forge->dropTable($table, true);
        }
    }
}
