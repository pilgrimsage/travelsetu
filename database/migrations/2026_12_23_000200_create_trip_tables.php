<?php

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_items', function (Blueprint $table) {
            $table->comment('The price list. AI and the itinerary builder may quote nothing else.');
            $table->id();
            $table->agency();
            $table->string('name');
            $table->string('category', 20)->comment('package, hotel, transfer, activity, flight, visa, other');
            $table->string('destination')->nullable();
            $table->unsignedSmallInteger('nights')->nullable();
            $table->string('hotel_category', 40)->nullable();
            $table->string('season')->nullable();
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->string('unit', 20)->default('person')->comment('person, night, vehicle, group');
            $table->decimal('price', 14, 2);
            $table->decimal('supplier_cost', 14, 2)->nullable()->comment('What the agency pays, never shown to a traveller');
            $table->char('currency', 3)->default('INR');
            $table->string('status', 12)->default('draft')->comment('draft, approved, archived');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();
            $table->index(['agency_id', 'status', 'category']);
        });

        Schema::create('itinerary_templates', function (Blueprint $table) {
            $table->comment('Plans to start from: the ready-made ones and those the agency saved.');
            $table->id();
            $table->agency();
            $table->string('name');
            $table->string('nickname')->nullable();
            $table->string('kind', 10)->default('master')->comment('master, copy');
            $table->foreignId('source_id')->nullable()->constrained('itinerary_templates')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->string('category', 40)->nullable();
            $table->string('destination');
            $table->unsignedSmallInteger('nights');
            $table->string('hotel_category', 40)->nullable();
            $table->string('design', 20)->default('journal');
            $table->jsonb('content')->comment('Days, hotels, included, excluded, notes, overview');
            $table->boolean('is_admin_only')->default(false);
            $table->boolean('is_ready_made')->default(false)->comment('came with the account, does not count towards the plan');
            $table->boolean('is_favourite')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['agency_id', 'kind']);
        });

        Schema::create('itineraries', function (Blueprint $table) {
            $table->comment('The plan made for one lead.');
            $table->id();
            $table->agency();
            $table->string('ref', 40);
            $table->foreignId('lead_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('template_id')->nullable()->constrained('itinerary_templates')->nullOnDelete();
            $table->string('title');
            $table->string('destination');
            $table->unsignedSmallInteger('nights');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['agency_id', 'ref']);
        });

        Schema::create('itinerary_versions', function (Blueprint $table) {
            $table->comment('Each version of a plan: days, price, design, and what the traveller did with it.');
            $table->id();
            $table->agency();
            $table->foreignId('itinerary_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->string('status', 12)->default('draft')->comment('draft, sent, approved, replaced');
            $table->jsonb('content')->comment('days, hotels, included, excluded, notes, overview');
            $table->jsonb('options')->default(new Expression("('{}')"))->comment('which fields and sections print, design, branding');
            $table->char('currency', 3)->default('INR');
            $table->unsignedSmallInteger('adults')->default(2);
            $table->unsignedSmallInteger('children')->default(0);
            $table->foreignId('price_item_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('base_price', 14, 2)->nullable();
            $table->decimal('supplier_cost', 14, 2)->nullable();
            $table->string('discount_type', 10)->nullable()->comment('amount, percent');
            $table->decimal('discount_value', 14, 2)->default(0);
            $table->string('discount_reason')->nullable();
            $table->boolean('show_original_price')->default(false);
            $table->decimal('price_per_person', 14, 2)->nullable();
            $table->decimal('total', 14, 2)->nullable();
            $table->date('valid_until')->nullable();
            $table->string('token', 48)->unique()->comment('Key of the page the traveller opens');
            $table->timestamp('sent_at')->nullable();
            $table->string('sent_via', 20)->nullable();
            $table->timestamp('viewed_at')->nullable();
            $table->unsignedInteger('views')->default(0);
            $table->timestamp('approved_at')->nullable();
            $table->string('approved_by_name')->nullable();
            $table->text('change_request')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['itinerary_id', 'number']);
        });

        Schema::create('trips', function (Blueprint $table) {
            $table->comment('A booking, made when a traveller confirms a plan.');
            $table->id();
            $table->agency();
            $table->string('ref', 40);
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('itinerary_version_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->string('destination');
            $table->string('destination_type', 15)->default('domestic')->comment('domestic, permit, international');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedSmallInteger('adults')->default(2);
            $table->unsignedSmallInteger('children')->default(0);
            $table->string('group_type', 30)->nullable();
            $table->decimal('total', 14, 2);
            $table->char('currency', 3)->default('INR');
            $table->string('status', 20)->default('awaiting_advance');
            $table->jsonb('wants')->default(new Expression("('{}')"))->comment('What the traveller asked for, such as hotel and vehicle');
            $table->text('requests')->nullable();
            $table->jsonb('document_rules')->default(new Expression("('{}')"))->comment('Which papers are required and which are optional');
            $table->jsonb('checklist')->default(new Expression("('{}')"))->comment('What the team ticked on the documents page');
            $table->jsonb('emergency_contacts')->default(new Expression("('[]')"))->comment('Names and numbers on the trip page');
            $table->string('profit_mode', 10)->default('package')->comment('package, items');
            $table->decimal('package_cost', 14, 2)->nullable();
            $table->decimal('package_sell', 14, 2)->nullable();
            $table->string('portal_token', 48)->unique()->comment('Key of the trip page');
            $table->string('portal_code_hash')->nullable()->comment('The sign-in code of the trip page');
            $table->timestamp('portal_code_expires_at')->nullable();
            $table->unsignedSmallInteger('portal_code_attempts')->default(0);
            $table->timestamp('itinerary_signed_at')->nullable();
            $table->string('itinerary_signed_name')->nullable();
            $table->timestamp('pack_approved_at')->nullable();
            $table->foreignId('pack_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('pack_sent_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['agency_id', 'ref']);
            $table->index(['agency_id', 'status', 'starts_on']);
        });

        Schema::table('tasks', fn (Blueprint $table) => $table->foreign('trip_id')->references('id')->on('trips')->cascadeOnDelete());
        Schema::table('calendar_events', fn (Blueprint $table) => $table->foreign('trip_id')->references('id')->on('trips')->cascadeOnDelete());
        Schema::table('conversations', fn (Blueprint $table) => $table->foreign('trip_id')->references('id')->on('trips')->nullOnDelete());

        Schema::create('trip_items', function (Blueprint $table) {
            $table->comment('Hotels, cars, flights, permits and the other parts of a trip, with cost and price.');
            $table->id();
            $table->agency();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20)->comment('See TripItemKind');
            $table->string('name');
            $table->string('vendor')->nullable();
            $table->string('vendor_phone', 32)->nullable();
            $table->string('vendor_email')->nullable();
            $table->string('reference')->nullable();
            $table->decimal('cost', 14, 2)->default(0);
            $table->decimal('sell', 14, 2)->default(0);
            $table->string('status', 12)->default('pending')->comment('pending, requested, confirmed, cancelled');
            $table->jsonb('details')->default(new Expression("('{}')"))->comment('The fields of its kind, see TripItemKind::fields()');
            $table->text('note')->nullable();
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['agency_id', 'status']);
        });

        Schema::create('travellers', function (Blueprint $table) {
            $table->comment('The people on a trip.');
            $table->id();
            $table->agency();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('ticket_name')->nullable();
            $table->string('relation', 40)->nullable();
            $table->date('born_on')->nullable();
            $table->string('gender', 20)->nullable();
            $table->string('phone', 32)->nullable();
            $table->boolean('is_lead')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('traveller_documents', function (Blueprint $table) {
            $table->comment('Passports, visas and other identity papers of a traveller.');
            $table->id();
            $table->agency();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->foreignId('traveller_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->text('number')->nullable()->comment('encrypted');
            $table->string('number_last4', 4)->nullable();
            $table->string('name_on_document')->nullable();
            $table->date('expires_on')->nullable();
            $table->string('status', 12)->default('missing')->comment('missing, in_process, received, verified, rejected');
            $table->string('path')->nullable();
            $table->string('file_name')->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->string('note')->nullable();
            $table->boolean('from_traveller')->default(false);
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->unique(['traveller_id', 'type']);
        });

        Schema::create('trip_files', function (Blueprint $table) {
            $table->comment('Tickets, hotel vouchers and supplier papers of a trip.');
            $table->id();
            $table->agency();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trip_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('category', 20)->default('other')->comment('ticket, hotel, permit, insurance, supplier, internal, other');
            $table->string('name');
            $table->string('path');
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            // Supplier and internal papers are never put in a traveller pack.
            $table->boolean('for_traveller')->default(true);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('deliveries', function (Blueprint $table) {
            $table->comment('What was sent to whom about a trip.');
            $table->id();
            $table->agency();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->foreignId('message_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 20)->comment('pack, papers, booking, ask');
            $table->string('audience', 12)->comment('traveller, team, other');
            $table->string('recipient');
            $table->string('channel', 20);
            $table->jsonb('items')->default(new Expression("('[]')"))->comment('Names of what went along');
            $table->text('message')->nullable();
            $table->timestamps();
        });

        Schema::create('terms_versions', function (Blueprint $table) {
            $table->comment('Each published version of the booking terms.');
            $table->id();
            $table->agency();
            $table->unsignedInteger('version');
            $table->jsonb('lines')->comment('The clauses, in order');
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['agency_id', 'version']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->comment('What a traveller has to pay: advance, balance or something extra.');
            $table->id();
            $table->agency();
            $table->string('number', 40);
            $table->foreignId('trip_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 12)->comment('advance, balance, extra');
            $table->string('title');
            $table->decimal('amount', 14, 2);
            $table->char('currency', 3)->default('INR');
            $table->string('status', 12)->default('draft');
            $table->date('due_on')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('token', 48)->unique()->comment('Key of the payment page');
            $table->jsonb('reminders')->default(new Expression("('[]')"))->comment('Days before the due date for which a reminder went out');
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['agency_id', 'number']);
            $table->index(['agency_id', 'status', 'due_on']);
        });

        Schema::create('payment_links', function (Blueprint $table) {
            $table->comment('Links at the payment gateway for an invoice.');
            $table->id();
            $table->agency();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('gateway', 20);
            $table->string('external_id')->index();
            $table->string('url', 500);
            $table->decimal('amount', 14, 2);
            $table->string('status', 12)->default('created')->comment('created, paid, cancelled, expired');
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payment_agreements', function (Blueprint $table) {
            $table->comment('What the traveller agreed to, saved before any money moves.');
            $table->id();
            $table->agency();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('terms_version_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->decimal('amount', 14, 2);
            $table->string('method', 20)->nullable();
            $table->jsonb('terms')->comment('The clauses as the traveller saw them');
            $table->string('ip', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->jsonb('device')->default(new Expression("('{}')"))->comment('platform, screen, timezone, language');
            $table->string('checksum', 64)->comment('SHA-256 over everything that was agreed');
            $table->timestamp('agreed_at');
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->comment('Money that came in.');
            $table->id();
            $table->agency();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trip_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('agreement_id')->nullable()->constrained('payment_agreements')->nullOnDelete();
            $table->decimal('amount', 14, 2);
            $table->char('currency', 3)->default('INR');
            $table->string('method', 20)->comment('upi, card, netbanking, wallet, bank_transfer, cash, cheque, other');
            $table->string('gateway', 20)->nullable();
            $table->string('gateway_payment_id')->nullable();
            $table->string('reference')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamp('paid_at');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['agency_id', 'gateway', 'gateway_payment_id']);
            $table->index(['agency_id', 'paid_at']);
        });

        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->comment('Lines a person adds to the account of a trip by hand, such as a refund.');
            $table->id();
            $table->agency();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->string('tag', 15)->comment('see Ledger::TAGS');
            $table->string('direction', 6)->comment('credit lowers what the traveller owes, debit raises it');
            $table->decimal('amount', 14, 2);
            $table->string('note', 500)->nullable();
            $table->date('entered_on');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('profit_lines', function (Blueprint $table) {
            $table->comment('Cost and price lines behind the profit of a trip.');
            $table->id();
            $table->agency();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trip_item_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->decimal('cost', 14, 2)->default(0);
            $table->decimal('sell', 14, 2)->default(0);
            $table->string('source', 12)->default('manual')->comment('manual, booking, itinerary');
            $table->boolean('is_hidden')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('papers', function (Blueprint $table) {
            $table->comment('Issued vouchers, proforma and tax invoices. Their figures are frozen, so a reprint is always the same.');
            $table->id();
            $table->agency();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 15)->comment('voucher, proforma, tax_invoice');
            $table->string('number', 40);
            $table->date('issued_on');
            $table->decimal('amount', 14, 2);
            $table->jsonb('snapshot')->comment('Figures, names and look on the day of issue');
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['agency_id', 'number']);
        });

        Rls::protect(
            'price_items', 'itinerary_templates', 'itineraries', 'itinerary_versions', 'trips', 'trip_items', 'travellers',
            'traveller_documents', 'trip_files', 'deliveries', 'terms_versions', 'invoices', 'payment_links',
            'payment_agreements', 'payments', 'ledger_entries', 'profit_lines', 'papers',
        );
    }

    public function down(): void
    {
        Schema::table('tasks', fn (Blueprint $table) => $table->dropForeign(['trip_id']));
        Schema::table('calendar_events', fn (Blueprint $table) => $table->dropForeign(['trip_id']));
        Schema::table('conversations', fn (Blueprint $table) => $table->dropForeign(['trip_id']));
        foreach ([
            'papers', 'profit_lines', 'ledger_entries', 'payments', 'payment_agreements', 'payment_links', 'invoices',
            'terms_versions', 'deliveries', 'trip_files', 'traveller_documents', 'travellers', 'trip_items', 'trips',
            'itinerary_versions', 'itineraries', 'itinerary_templates', 'price_items',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
