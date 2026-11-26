<?php

namespace Database\Seeders;

use App\Models\Ward;
use Illuminate\Database\Seeder;

class WardSeeder extends Seeder
{
    /**
     * All 24 BMC wards with their real Mumbai area names.
     * Ward names follow the BMC convention (e.g. "K-East"); codes use
     * the short form (e.g. "K/E").
     */
    public function run(): void
    {
        $wards = [
            ['name' => 'A', 'code' => 'A', 'area_name' => 'Colaba–Fort'],
            ['name' => 'B', 'code' => 'B', 'area_name' => 'Masjid Bunder–Dongri'],
            ['name' => 'C', 'code' => 'C', 'area_name' => 'Marine Lines–Girgaon'],
            ['name' => 'D', 'code' => 'D', 'area_name' => 'Malabar Hill–Grant Road'],
            ['name' => 'E', 'code' => 'E', 'area_name' => 'Byculla–Mazgaon'],
            ['name' => 'F-North', 'code' => 'F/N', 'area_name' => 'Matunga–Sion'],
            ['name' => 'F-South', 'code' => 'F/S', 'area_name' => 'Parel–Lalbaug'],
            ['name' => 'G-North', 'code' => 'G/N', 'area_name' => 'Dadar–Mahim'],
            ['name' => 'G-South', 'code' => 'G/S', 'area_name' => 'Worli–Lower Parel'],
            ['name' => 'H-East', 'code' => 'H/E', 'area_name' => 'Santacruz East–Khar East'],
            ['name' => 'H-West', 'code' => 'H/W', 'area_name' => 'Bandra West–Khar West'],
            ['name' => 'K-East', 'code' => 'K/E', 'area_name' => 'Andheri East'],
            ['name' => 'K-West', 'code' => 'K/W', 'area_name' => 'Andheri West'],
            ['name' => 'L', 'code' => 'L', 'area_name' => 'Kurla'],
            ['name' => 'M-East', 'code' => 'M/E', 'area_name' => 'Govandi–Mankhurd'],
            ['name' => 'M-West', 'code' => 'M/W', 'area_name' => 'Chembur'],
            ['name' => 'N', 'code' => 'N', 'area_name' => 'Ghatkopar'],
            ['name' => 'P-North', 'code' => 'P/N', 'area_name' => 'Malad'],
            ['name' => 'P-South', 'code' => 'P/S', 'area_name' => 'Goregaon'],
            ['name' => 'R-Central', 'code' => 'R/C', 'area_name' => 'Borivali'],
            ['name' => 'R-North', 'code' => 'R/N', 'area_name' => 'Dahisar'],
            ['name' => 'R-South', 'code' => 'R/S', 'area_name' => 'Kandivali'],
            ['name' => 'S', 'code' => 'S', 'area_name' => 'Bhandup'],
            ['name' => 'T', 'code' => 'T', 'area_name' => 'Mulund'],
        ];

        foreach ($wards as $ward) {
            Ward::updateOrCreate(['code' => $ward['code']], $ward);
        }
    }
}
