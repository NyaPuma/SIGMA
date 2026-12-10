<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @var array<string, string>
     */
    private const CONNECTIONS = [
        'tickets' => 'maintenance',
        'ticket_types' => 'maintenance',
        'ticket_statuses' => 'maintenance',
        'equipments' => 'assets',
        'users' => 'core',
    ];

    /**
     * English is the application's source language, so enum-backed values are
     * stored in English too. Existing rows are migrated; no data is dropped.
     */
    public function up(): void
    {
        $driver = DB::connection('maintenance')->getDriverName();

        if ($driver === 'pgsql') {
            DB::connection('maintenance')->statement('ALTER TABLE tickets DROP CONSTRAINT IF EXISTS tickets_priority_check');
            DB::connection('assets')->statement('ALTER TABLE equipments DROP CONSTRAINT IF EXISTS equipments_status_check');
        }

        Schema::connection('maintenance')->table('tickets', function (Blueprint $table) {
            $table->string('priority', 20)->default('medium')->change();
        });

        Schema::connection('assets')->table('equipments', function (Blueprint $table) {
            $table->string('status', 20)->default('operational')->change();
        });

        $this->mapColumn('tickets', 'priority', [
            'baixa' => 'low',
            'média' => 'medium',
            'alta' => 'high',
            'crítica' => 'critical',
        ]);

        $this->mapColumn('equipments', 'status', [
            'operacional' => 'operational',
            'manutenção' => 'maintenance',
            'avariado' => 'faulty',
            'abatido' => 'retired',
        ]);

        $this->mapStatus('aberta', 'open', 'OPEN');
        $this->mapStatus('em curso', 'in_progress', 'IN_PROGRESS');
        $this->mapStatus('fechada', 'closed', 'CLOSED');
        $this->mapStatus('cancelada', 'cancelled', 'CANCELLED');
        $this->mapStatus('pendente orçamento', 'pending_budget', 'PENDING_BUDGET');
        $this->mapStatus('recusada', 'rejected', 'REJECTED');
        $this->mapStatus('aguarda peças', 'waiting_parts', 'WAITING_PARTS');
        $this->mapStatus('em revisão', 'under_review', 'UNDER_REVIEW');
        $this->mapStatus('sem rede', 'no_network', 'NO_NETWORK');

        $this->mapColumn('users', 'theme', [
            'claro-laranja' => 'light-orange', 'escuro-laranja' => 'dark-orange',
            'claro-azul' => 'light-blue', 'escuro-azul' => 'dark-blue',
            'claro-verde' => 'light-green', 'escuro-verde' => 'dark-green',
            'claro-vinho' => 'light-wine', 'escuro-vinho' => 'dark-wine',
            'claro-roxo' => 'light-purple', 'escuro-roxo' => 'dark-purple',
            'claro-teal' => 'light-teal', 'escuro-teal' => 'dark-teal',
            'claro-dourado' => 'light-gold', 'escuro-dourado' => 'dark-gold',
            'claro-grafite' => 'light-graphite', 'escuro-grafite' => 'dark-graphite',
            'claro-rosa' => 'light-pink', 'escuro-rosa' => 'dark-pink',
            'claro-limao' => 'light-lemon', 'escuro-limao' => 'dark-lemon',
            'claro-indigo' => 'light-indigo', 'escuro-indigo' => 'dark-indigo',
            'claro-ciano' => 'light-cyan', 'escuro-ciano' => 'dark-cyan',
            'claro-fuchsia' => 'light-fuchsia', 'escuro-fuchsia' => 'dark-fuchsia',
            'claro-castanho' => 'light-brown', 'escuro-castanho' => 'dark-brown',
        ]);

        DB::connection('maintenance')->table('ticket_types')->where('name', 'Rede / Internet')->update(['name' => 'Network / Internet']);
        DB::connection('maintenance')->table('ticket_types')->where('name', 'Rede')->update(['name' => 'Network']);

        DB::connection('maintenance')->table('ticket_types')->where('code', 'REDE')->update(['code' => 'NETWORK']);
        DB::connection('maintenance')->table('ticket_types')->where('name', 'Network / Internet')->update([
            'description' => 'Connection failures, cabling, Wi-Fi, routers or local server access.',
        ]);
        DB::connection('maintenance')->table('ticket_types')->where('name', 'Hardware')->update([
            'description' => 'Physical problems in computers, printers, peripherals or components.',
        ]);
        DB::connection('maintenance')->table('ticket_types')->where('name', 'Software')->update([
            'description' => 'Problems with the operating system, applications, licenses or slow software.',
        ]);
    }

    public function down(): void
    {
        $this->mapColumn('tickets', 'priority', [
            'low' => 'baixa',
            'medium' => 'média',
            'high' => 'alta',
            'critical' => 'crítica',
        ]);

        $this->mapColumn('equipments', 'status', [
            'operational' => 'operacional',
            'maintenance' => 'manutenção',
            'faulty' => 'avariado',
            'retired' => 'abatido',
        ]);

        $this->mapStatus('open', 'aberta', 'ABERTA');
        $this->mapStatus('in_progress', 'em curso', 'EM_CURSO');
        $this->mapStatus('closed', 'fechada', 'FECHADA');
        $this->mapStatus('cancelled', 'cancelada', 'CANCELADA');
        $this->mapStatus('pending_budget', 'pendente orçamento', 'PENDENTE_ORCAMENTO');
        $this->mapStatus('rejected', 'recusada', 'RECUSADA');
        $this->mapStatus('waiting_parts', 'aguarda peças', 'AGUARDA_PECAS');
        $this->mapColumn('users', 'theme', [
            'light-orange' => 'claro-laranja', 'dark-orange' => 'escuro-laranja',
            'light-blue' => 'claro-azul', 'dark-blue' => 'escuro-azul',
            'light-green' => 'claro-verde', 'dark-green' => 'escuro-verde',
            'light-wine' => 'claro-vinho', 'dark-wine' => 'escuro-vinho',
            'light-purple' => 'claro-roxo', 'dark-purple' => 'escuro-roxo',
            'light-teal' => 'claro-teal', 'dark-teal' => 'escuro-teal',
            'light-gold' => 'claro-dourado', 'dark-gold' => 'escuro-dourado',
            'light-graphite' => 'claro-grafite', 'dark-graphite' => 'escuro-grafite',
            'light-pink' => 'claro-rosa', 'dark-pink' => 'escuro-rosa',
            'light-lemon' => 'claro-limao', 'dark-lemon' => 'escuro-limao',
            'light-indigo' => 'claro-indigo', 'dark-indigo' => 'escuro-indigo',
            'light-cyan' => 'claro-ciano', 'dark-cyan' => 'escuro-ciano',
            'light-fuchsia' => 'claro-fuchsia', 'dark-fuchsia' => 'escuro-fuchsia',
            'light-brown' => 'claro-castanho', 'dark-brown' => 'escuro-castanho',
        ]);
        $this->mapStatus('under_review', 'em revisão', 'EM_REVISAO');
        $this->mapStatus('no_network', 'sem rede', 'SEM_REDE');
    }

    /**
     * @param  array<string, string>  $values
     */
    private function mapColumn(string $table, string $column, array $values): void
    {
        foreach ($values as $old => $new) {
            DB::connection(self::CONNECTIONS[$table])->table($table)->where($column, $old)->update([$column => $new]);
        }
    }

    private function mapStatus(string $oldName, string $newName, string $newCode): void
    {
        $row = DB::connection('maintenance')->table('ticket_statuses')->where('name', $oldName)->first();

        if ($row === null) {
            return;
        }

        DB::connection('maintenance')->table('ticket_statuses')->where('id', $row->id)->update([
            'name' => $newName,
            'code' => $newCode,
        ]);
    }
};
