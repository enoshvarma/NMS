<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tables for Ahuva NMS network discovery, end device identification,
 * network health (loops, storms, topology changes) and topology history.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ahuva_endpoints', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('mac_address', 12)->unique();
            $table->string('vendor', 255)->nullable();
            $table->string('brand', 64)->nullable();
            $table->string('device_type', 32)->default('unknown');
            $table->unsignedTinyInteger('type_confidence')->default(0);
            $table->text('type_reasons')->nullable();
            $table->string('hostname', 255)->nullable();
            $table->string('ip_address', 64)->nullable()->index();
            $table->unsignedInteger('device_id')->nullable()->index();
            $table->unsignedInteger('port_id')->nullable()->index();
            $table->unsignedInteger('vlan')->nullable();
            $table->unsignedInteger('monitored_device_id')->nullable();
            $table->boolean('indirect')->default(false);
            $table->text('open_ports')->nullable();
            $table->string('http_title', 128)->nullable();
            $table->string('netbios_name', 64)->nullable();
            $table->unsignedTinyInteger('ttl')->nullable();
            $table->unsignedInteger('previous_port_id')->nullable();
            $table->unsignedInteger('move_count')->default(0);
            $table->timestamp('last_moved_at')->nullable();
            $table->timestamp('first_seen')->nullable();
            $table->timestamp('last_seen')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('ahuva_discovered_hosts', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('address', 128)->unique();
            $table->string('ip_address', 64)->nullable()->index();
            $table->string('mac_address', 12)->nullable()->index();
            $table->string('vendor', 255)->nullable();
            $table->string('brand', 64)->nullable();
            $table->string('hostname', 255)->nullable();
            $table->string('sys_name', 255)->nullable();
            $table->text('sys_descr')->nullable();
            $table->string('sys_object_id', 255)->nullable();
            $table->unsignedInteger('snmp_secret_id')->nullable();
            $table->string('snmp_version', 8)->nullable();
            $table->boolean('ping_alive')->nullable();
            $table->unsignedTinyInteger('ttl')->nullable();
            $table->text('open_ports')->nullable();
            $table->string('http_title', 128)->nullable();
            $table->string('http_server', 128)->nullable();
            $table->string('netbios_name', 64)->nullable();
            $table->string('device_type', 32)->default('unknown');
            $table->unsignedTinyInteger('type_confidence')->default(0);
            $table->text('type_reasons')->nullable();
            $table->string('sources', 128)->nullable();
            $table->string('seen_via', 255)->nullable();
            $table->string('recommendation', 16)->default('none');
            $table->string('recommendation_reason', 255)->nullable();
            $table->string('status', 16)->default('new')->index();
            $table->unsignedInteger('device_id')->nullable();
            $table->timestamp('first_seen')->nullable();
            $table->timestamp('last_seen')->nullable();
            $table->timestamp('last_scanned_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ahuva_network_issues', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('fingerprint', 191)->unique();
            $table->string('type', 32)->index();
            $table->string('severity', 16);
            $table->unsignedInteger('device_id')->nullable()->index();
            $table->unsignedInteger('port_id')->nullable();
            $table->unsignedInteger('remote_device_id')->nullable();
            $table->unsignedInteger('remote_port_id')->nullable();
            $table->string('title', 255);
            $table->text('details')->nullable();
            $table->unsignedInteger('count')->default(1);
            $table->timestamp('first_seen')->nullable();
            $table->timestamp('last_seen')->nullable();
            $table->timestamp('resolved_at')->nullable()->index();
            $table->timestamp('acknowledged_at')->nullable();
            $table->string('acknowledged_by', 64)->nullable();
            $table->timestamps();
        });

        Schema::create('ahuva_topology_snapshots', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->timestamp('taken_at')->nullable()->index();
            $table->unsignedInteger('node_count')->default(0);
            $table->unsignedInteger('edge_count')->default(0);
            $table->unsignedInteger('endpoint_count')->default(0);
            $table->longText('graph');
            $table->timestamps();
        });

        Schema::create('ahuva_scan_runs', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('status', 16)->default('running');
            $table->string('trigger', 16)->default('schedule');
            $table->text('networks')->nullable();
            $table->unsignedInteger('targets')->default(0);
            $table->unsignedInteger('scanned')->default(0);
            $table->unsignedInteger('alive')->default(0);
            $table->unsignedInteger('snmp')->default(0);
            $table->unsignedInteger('new_hosts')->default(0);
            $table->string('message', 255)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ahuva_state', function (Blueprint $table): void {
            $table->string('key', 191)->primary();
            $table->longText('value')->nullable();
            $table->timestamp('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ahuva_state');
        Schema::dropIfExists('ahuva_scan_runs');
        Schema::dropIfExists('ahuva_topology_snapshots');
        Schema::dropIfExists('ahuva_network_issues');
        Schema::dropIfExists('ahuva_discovered_hosts');
        Schema::dropIfExists('ahuva_endpoints');
    }
};
