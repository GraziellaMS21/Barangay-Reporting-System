<?php

namespace App\Console\Commands;

use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Console\Command;

class AppDemoCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:demo {--force : Force the operation to run when in production}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Wipe database and seed rich demo dataset for testing, demos, and evaluation';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('Resetting database and seeding full demo dataset...');

        $this->call('migrate:fresh', [
            '--force' => $this->option('force'),
        ]);

        $this->info('Seeding baseline and existing demo data...');
        $this->call('db:seed', [
            '--class' => DatabaseSeeder::class,
            '--force' => $this->option('force'),
        ]);

        $this->info('Seeding Phase 0 demo cases, personnel, and portal accounts...');
        $this->call('db:seed', [
            '--class' => DemoDataSeeder::class,
            '--force' => $this->option('force'),
        ]);

        $this->newLine();
        $this->info('================================================================');
        $this->info(' Demo environment is ready! Test credentials:');
        $this->info(' ---------------------------------------------------------------');
        $this->info(' Punong Barangay: punong.barangay@calarian.gov.ph | Captain, admin');
        $this->info(' Secretary:      secretary@calarian.gov.ph       | Barangay Secretary, admin; dockets cases, issues summons');
        $this->info(' Tanod Desk:     tanod.desk@calarian.gov.ph      | Front desk: walk-in blotters and complaints, concern queue');
        $this->info(' Kagawad PO:     kagawad.peace@calarian.gov.ph   | Committee on Peace and Order, read-only oversight');
        $this->info(' Kagawad HS:     kagawad.health@calarian.gov.ph  | Committee on Health and Sanitation');
        $this->info(' Kagawad Infra:  kagawad.infra@calarian.gov.ph   | Committee on Infrastructure');
        $this->info(' Pangkat:        pangkat@calarian.gov.ph         | Pangkat Chairman');
        $this->info(' BHW:            bhw@calarian.gov.ph             | Barangay Health Worker');
        $this->info(' Maintenance:    maintenance@calarian.gov.ph     | Maintenance Worker');
        $this->info(' Agency:         cswdo@zamboanga.gov.ph          | CSWDO');
        $this->info(' Agency:         engineering@zamboanga.gov.ph    | City Engineering');
        $this->info(' Agency:         health@zamboanga.gov.ph         | City Health Office');
        $this->info(' Password for every account: password123');
        $this->info(' ---------------------------------------------------------------');
        $this->info(' URL:      '.url('/login'));
        $this->info(' UI Guide: '.url('/admin/_ui'));
        $this->info('================================================================');

        return Command::SUCCESS;
    }
}