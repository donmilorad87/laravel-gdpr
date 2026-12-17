<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $prefix = config('gdpr.table_prefix', 'gdpr_');

        Schema::create($prefix.'consents', function (Blueprint $table) {
            $table->id();
            $table->uuid('consent_id')->index();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('action', 16);
            $table->json('services');
            $table->json('categories');
            $table->unsignedInteger('consent_version');
            $table->unsignedInteger('policy_version')->nullable();
            $table->char('banner_hash', 64)->nullable();
            $table->string('locale', 12)->nullable();
            $table->string('page', 255)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });

        Schema::create($prefix.'requests', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('type', 16);
            $table->string('status', 16)->index();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('email', 255)->index();
            $table->string('name', 255)->nullable();
            $table->text('details')->nullable();
            $table->char('verify_token_hash', 64)->nullable()->unique();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('due_at')->nullable()->index();
            $table->timestamp('extended_until')->nullable();
            $table->text('extension_reason')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('response')->nullable();
            $table->unsignedBigInteger('handled_by')->nullable();
            $table->timestamps();
        });

        Schema::create($prefix.'request_events', function (Blueprint $table) use ($prefix) {
            $table->id();
            $table->foreignId('request_id')->constrained($prefix.'requests')->cascadeOnDelete();
            $table->string('actor', 32);
            $table->string('event', 32);
            $table->text('note')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create($prefix.'processing_activities', function (Blueprint $table) {
            $table->id();
            $table->string('name', 255);
            $table->text('purpose');
            $table->string('legal_basis', 32);
            $table->text('legitimate_interest')->nullable();
            $table->text('data_subjects')->nullable();
            $table->text('data_categories')->nullable();
            $table->boolean('special_categories')->default(false);
            $table->text('special_categories_note')->nullable();
            $table->text('recipients')->nullable();
            $table->text('third_country_transfers')->nullable();
            $table->text('transfer_safeguards')->nullable();
            $table->text('retention')->nullable();
            $table->text('security_measures')->nullable();
            $table->string('role', 16)->default('controller');
            $table->timestamps();
        });

        Schema::create($prefix.'breaches', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('title', 255);
            $table->timestamp('detected_at')->nullable();
            $table->timestamp('occurred_at')->nullable();
            $table->text('description')->nullable();
            $table->text('data_categories')->nullable();
            $table->unsignedInteger('subjects_count')->nullable();
            $table->unsignedInteger('records_count')->nullable();
            $table->text('consequences')->nullable();
            $table->text('measures')->nullable();
            $table->string('risk', 8)->default('low');
            $table->timestamp('authority_deadline')->nullable()->index();
            $table->timestamp('authority_notified_at')->nullable();
            $table->string('authority_reference', 255)->nullable();
            $table->text('delay_reason')->nullable();
            $table->timestamp('subjects_notified_at')->nullable();
            $table->string('status', 16)->default('open')->index();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create($prefix.'policies', function (Blueprint $table) {
            $table->id();
            $table->string('document', 16);
            $table->unsignedInteger('version');
            $table->string('title', 255);
            $table->text('summary_of_changes')->nullable();
            $table->string('url', 2048)->nullable();
            $table->longText('body')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->boolean('requires_reconsent')->default(false);
            $table->timestamps();
            $table->unique(['document', 'version']);
        });

        Schema::create($prefix.'acceptances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('document', 16);
            $table->unsignedInteger('version');
            $table->timestamp('accepted_at');
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
        });

        Schema::create($prefix.'settings', function (Blueprint $table) {
            $table->string('key', 64)->primary();
            $table->json('value');
            $table->timestamp('updated_at')->nullable();
        });

        $this->seedRegister($prefix.'processing_activities');
    }

    public function down(): void
    {
        $prefix = config('gdpr.table_prefix', 'gdpr_');
        foreach (['settings', 'acceptances', 'policies', 'breaches', 'processing_activities', 'request_events', 'requests', 'consents'] as $name) {
            Schema::dropIfExists($prefix.$name);
        }
    }

    /** The site's own processing activities (Art. 30); the admin edits them in the register. */
    private function seedRegister(string $table): void
    {
        $now = now();
        $rows = [
            ['User accounts', 'Sign-in, profile and account security.', 'contract', 'Registered users', 'Username, e-mail, password hash, profile details, sign-in dates', 'Hosting provider', 'Until the account is deleted, or after the inactivity period'],
            ['Galleries and content', 'Publishing the galleries, places and photos users upload.', 'contract', 'Registered users, visitors', 'Content, photo metadata including location, author name', 'Hosting provider, public visitors', 'Until the user deletes the content or the account'],
            ['Contact and privacy requests', 'Answering messages and data-subject requests (Art. 12–22).', 'legal_obligation', 'Users, visitors, requesters', 'Name, e-mail, request details, correspondence', 'E-mail provider', '36 months after the request is closed'],
            ['Consent log', 'Proving cookie consent (Art. 7(1)).', 'legal_obligation', 'Visitors, users', 'Consent id, choices, anonymised IP, browser, date', 'None', '24 months'],
            ['Server logs', 'Security and troubleshooting.', 'legitimate_interests', 'Visitors, users', 'IP address, browser, requested URL, date', 'Hosting provider', '14 days'],
            ['E-mails', 'Account and service e-mails (verification, password reset, notices).', 'contract', 'Registered users', 'E-mail address, message content', 'E-mail provider', 'Per the e-mail provider\'s retention'],
        ];
        foreach ($rows as [$name, $purpose, $basis, $subjects, $categories, $recipients, $retention]) {
            DB::table($table)->insert([
                'name' => $name, 'purpose' => $purpose, 'legal_basis' => $basis,
                'legitimate_interest' => $basis === 'legitimate_interests' ? 'Keeping the service secure and available.' : null,
                'data_subjects' => $subjects, 'data_categories' => $categories, 'special_categories' => false,
                'recipients' => $recipients, 'third_country_transfers' => 'None', 'retention' => $retention,
                'security_measures' => 'HTTPS, hashed passwords, access limited to administrators, backups.',
                'role' => 'controller', 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }
};
