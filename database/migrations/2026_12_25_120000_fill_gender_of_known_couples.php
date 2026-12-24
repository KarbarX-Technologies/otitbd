<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Where one of a couple is known to be a man or a woman and the other is empty, fill in the
     * other. Left alone when two husbands or wives would give two answers.
     */
    public function up(): void
    {
        do {
            $filled = DB::update(<<<'SQL'
                update people set gender = known.gender
                from (
                    select couple.id, case min(other.gender) when 'male' then 'female' else 'male' end as gender
                    from (
                        select from_person_id as id, to_person_id as other_id from family_links where type = 'spouse_of' and approved_at is not null
                        union select to_person_id, from_person_id from family_links where type = 'spouse_of' and approved_at is not null
                    ) couple
                    join people other on other.id = couple.other_id and other.gender is not null
                    group by couple.id having count(distinct other.gender) = 1
                ) known
                where people.id = known.id and people.gender is null
                SQL);
        } while ($filled > 0);
    }

    /** What was filled in cannot be told apart from what a family wrote. */
    public function down(): void {}
};
