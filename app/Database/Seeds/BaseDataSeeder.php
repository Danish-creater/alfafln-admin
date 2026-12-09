<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Reference data every environment needs: subjects, programmes, the current academic year.
 * Safe to run more than once.  php spark db:seed BaseDataSeeder
 */
class BaseDataSeeder extends Seeder
{
    public function run()
    {
        $subjects = [
            ['hin', 'हिंदी', 'Hindi'], ['eng', 'English', 'English'], ['mat', 'गणित', 'Mathematics'],
            ['evs', 'EVS (पर्यावरण)', 'EVS'], ['oth', 'अन्य भाषा', 'Other language'], ['cs', 'कंप्यूटर साइंस', 'Computer Science'],
        ];
        foreach ($subjects as [$code, $hi, $en]) {
            if (! $this->db->table('subjects')->where('code', $code)->countAllResults()) {
                $this->db->table('subjects')->insert(['code' => $code, 'name_hi' => $hi, 'name_en' => $en]);
            }
        }

        foreach ([['rct_intervention', 'RCT (intervention)'], ['geo_high_touch', 'Geography-wide, high-touch'], ['light_touch', 'Light-touch']] as [$code, $name]) {
            if (! $this->db->table('programmes')->where('code', $code)->countAllResults()) {
                $this->db->table('programmes')->insert(['code' => $code, 'name' => $name]);
            }
        }

        // Indian school year: April to March
        $y     = (int) date('n') >= 4 ? (int) date('Y') : (int) date('Y') - 1;
        $label = $y . '-' . substr((string) ($y + 1), 2);
        if (! $this->db->table('academic_years')->where('label', $label)->countAllResults()) {
            $this->db->table('academic_years')->update(['is_current' => 0]);
            $this->db->table('academic_years')->insert(['label' => $label, 'starts_on' => "{$y}-04-01", 'ends_on' => ($y + 1) . '-03-31', 'is_current' => 1]);
        }
    }
}
