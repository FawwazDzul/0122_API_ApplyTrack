<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Skill;
use App\Models\User;
use App\Models\Vacancy;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Katalog Master Skills (15 skill baku untuk Non-AI Skill Matching)
        $catalog = [
            ['name' => 'Kotlin', 'category' => 'Mobile'],
            ['name' => 'Jetpack Compose', 'category' => 'Mobile'],
            ['name' => 'Android SDK', 'category' => 'Mobile'],
            ['name' => 'MVVM', 'category' => 'Mobile'],
            ['name' => 'Laravel', 'category' => 'Backend'],
            ['name' => 'PHP', 'category' => 'Backend'],
            ['name' => 'REST API', 'category' => 'Backend'],
            ['name' => 'MySQL', 'category' => 'Database'],
            ['name' => 'Git', 'category' => 'Tools'],
            ['name' => 'Figma', 'category' => 'UI/UX'],
            ['name' => 'UI/UX Design', 'category' => 'UI/UX'],
            ['name' => 'Software Testing', 'category' => 'QA'],
            ['name' => 'Python', 'category' => 'Data'],
            ['name' => 'SQL Analytics', 'category' => 'Data'],
            ['name' => 'Komunikasi Tim', 'category' => 'Soft Skill'],
        ];

        $skillsByName = [];
        foreach ($catalog as $item) {
            $skill = Skill::firstOrCreate(
                ['name' => $item['name']],
                ['category' => $item['category']]
            );
            $skillsByName[$skill->name] = $skill->id;
        }

        $demoPasswordHash = Hash::make('password123');

        // 2. Minimal 2 Akun Student Demo (untuk pengujian kepemilikan HTTP 403)
        $student1 = User::updateOrCreate(
            ['email' => 'student@applytrack.test'],
            [
                'name' => 'Muhammad Fawwaz Naufal',
                'password_hash' => $demoPasswordHash,
                'role' => User::ROLE_STUDENT,
                'phone' => '081234567890',
                'bio' => 'Mahasiswa Teknologi Informasi UMY fokus pada pengembangan aplikasi Android Kotlin & Jetpack Compose.',
            ]
        );

        $student2 = User::updateOrCreate(
            ['email' => 'student2@applytrack.test'],
            [
                'name' => 'Aisyah Putri Rahmawati',
                'password_hash' => $demoPasswordHash,
                'role' => User::ROLE_STUDENT,
                'phone' => '081398765432',
                'bio' => 'Mahasiswa Sistem Informasi peminat Backend Laravel, MySQL, dan Quality Assurance.',
            ]
        );

        // Seed beberapa skill awal untuk Student 1 & Student 2
        $student1->skills()->syncWithoutDetaching([
            $skillsByName['Kotlin'] => ['proficiency_level' => 'ADVANCED'],
            $skillsByName['Jetpack Compose'] => ['proficiency_level' => 'INTERMEDIATE'],
            $skillsByName['MVVM'] => ['proficiency_level' => 'INTERMEDIATE'],
            $skillsByName['REST API'] => ['proficiency_level' => 'INTERMEDIATE'],
            $skillsByName['Git'] => ['proficiency_level' => 'ADVANCED'],
        ]);

        $student2->skills()->syncWithoutDetaching([
            $skillsByName['Laravel'] => ['proficiency_level' => 'INTERMEDIATE'],
            $skillsByName['MySQL'] => ['proficiency_level' => 'INTERMEDIATE'],
            $skillsByName['Software Testing'] => ['proficiency_level' => 'BEGINNER'],
        ]);

        // 3. Minimal 2 Akun Recruiter Demo + Tepat 1 Perusahaan Masing-Masing (BR-01)
        $recruiter1 = User::updateOrCreate(
            ['email' => 'recruiter@applytrack.test'],
            [
                'name' => 'Raka Pratama (HR Tech)',
                'password_hash' => $demoPasswordHash,
                'role' => User::ROLE_RECRUITER,
                'phone' => '081122334455',
                'bio' => 'Technical Recruiter di PT Nusantara Digital Karya.',
            ]
        );

        $recruiter2 = User::updateOrCreate(
            ['email' => 'recruiter2@applytrack.test'],
            [
                'name' => 'Dina Lestari (People Ops)',
                'password_hash' => $demoPasswordHash,
                'role' => User::ROLE_RECRUITER,
                'phone' => '081199887766',
                'bio' => 'Talent Acquisition di CV Kreasi Data Jogja.',
            ]
        );

        $company1 = Company::updateOrCreate(
            ['recruiter_id' => $recruiter1->id],
            [
                'name' => 'PT Nusantara Digital Karya',
                'industry' => 'Teknologi & Software',
                'description' => 'Perusahaan teknologi pengembangan produk mobile Android, web enterprise, dan cloud di Yogyakarta.',
                'address' => 'Jl. Kaliurang KM 7, Sleman, DI Yogyakarta',
                'website' => 'https://nusantaradigital.example.id',
                'is_active' => true,
            ]
        );

        $company2 = Company::updateOrCreate(
            ['recruiter_id' => $recruiter2->id],
            [
                'name' => 'CV Kreasi Data Jogja',
                'industry' => 'Data & Produk Digital',
                'description' => 'Studio rekayasa data, desain UI/UX, dan penjaminan kualitas perangkat lunak untuk sektor pendidikan.',
                'address' => 'Jl. Ringroad Selatan, Bantul, DI Yogyakarta',
                'website' => 'https://kreasidata.example.id',
                'is_active' => true,
            ]
        );

        // 4. Minimal 5 Lowongan Magang dengan Variasi Syarat Skill (termasuk 1 tanpa syarat skill untuk FR-MATCH-03)
        $vacanciesData = [
            [
                'company_id' => $company1->id,
                'title' => 'Android Developer Intern (Jetpack Compose)',
                'description' => 'Membangun fitur aplikasi mobile Android berbasis Kotlin, Jetpack Compose, dan arsitektur MVVM bersama tim produk.',
                'requirements' => 'Mahasiswa aktif S1 TI/SI semester 5–7, memahami Kotlin dan REST API.',
                'location' => 'Yogyakarta',
                'work_mode' => Vacancy::WORK_MODE_HYBRID,
                'deadline' => now()->addDays(30),
                'status' => Vacancy::STATUS_OPEN,
                'skills' => ['Kotlin', 'Jetpack Compose', 'MVVM', 'REST API', 'Git'],
            ],
            [
                'company_id' => $company1->id,
                'title' => 'Backend Laravel Developer Intern',
                'description' => 'Merancang endpoint REST API, migrasi MySQL, dan pengujian otomatis pada platform layanan edukasi.',
                'requirements' => 'Memahami dasar PHP, Laravel, perancangan basis data MySQL, dan Git.',
                'location' => 'Yogyakarta',
                'work_mode' => Vacancy::WORK_MODE_ONSITE,
                'deadline' => now()->addDays(25),
                'status' => Vacancy::STATUS_OPEN,
                'skills' => ['Laravel', 'PHP', 'REST API', 'MySQL', 'Git'],
            ],
            [
                'company_id' => $company1->id,
                'title' => 'Mobile QA & Release Intern (General)',
                'description' => 'Membantu pengujian skenario fungsional aplikasi Android sebelum rilis. Terbuka untuk semua latar belakang.',
                'requirements' => 'Teliti, komunikatif, dan bersedia mempelajari alur pengujian aplikasi mobile.',
                'location' => 'Remote Indonesia',
                'work_mode' => Vacancy::WORK_MODE_REMOTE,
                'deadline' => now()->addDays(40),
                'status' => Vacancy::STATUS_OPEN,
                'skills' => [], // Sengaja kosong untuk uji fallback FR-MATCH-03 ("Kecocokan belum dapat dihitung")
            ],
            [
                'company_id' => $company2->id,
                'title' => 'UI/UX Product Designer Intern',
                'description' => 'Merancang wireframe, design system Material 3, dan prototipe interaktif aplikasi mobile.',
                'requirements' => 'Menguasai Figma, prinsip hierarki visual, dan kolaborasi dengan developer.',
                'location' => 'Yogyakarta',
                'work_mode' => Vacancy::WORK_MODE_HYBRID,
                'deadline' => now()->addDays(20),
                'status' => Vacancy::STATUS_OPEN,
                'skills' => ['Figma', 'UI/UX Design', 'Komunikasi Tim'],
            ],
            [
                'company_id' => $company2->id,
                'title' => 'Data Analyst Intern',
                'description' => 'Mengolah data evaluasi program magang menggunakan Python dan query SQL.',
                'requirements' => 'Memahami dasar Python, SQL Analytics, dan pelaporan visual.',
                'location' => 'Jakarta / Remote',
                'work_mode' => Vacancy::WORK_MODE_REMOTE,
                'deadline' => now()->addDays(35),
                'status' => Vacancy::STATUS_OPEN,
                'skills' => ['Python', 'SQL Analytics', 'MySQL'],
            ],
        ];

        foreach ($vacanciesData as $vData) {
            $skillNames = $vData['skills'];
            unset($vData['skills']);

            $vacancy = Vacancy::updateOrCreate(
                [
                    'company_id' => $vData['company_id'],
                    'title' => $vData['title'],
                ],
                $vData
            );

            $syncIds = array_values(array_filter(array_map(
                fn (string $name) => $skillsByName[$name] ?? null,
                $skillNames
            )));
            $vacancy->skills()->sync($syncIds);
        }
    }
}
