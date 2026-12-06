<?php

namespace Database\Seeders\FinalQa;

use App\Models\AcademicStructure\AcademicDepartment;
use App\Models\Faculty;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final class UniversityAccounts
{
    private string $passwordHash;

    public function __construct(string $password)
    {
        $this->passwordHash = Hash::make($password);
    }

    public function create(string $key, string $firstName, string $lastName, string $role, string $gender = 'male'): User
    {
        $user = User::forceCreate(['first_name' => $firstName, 'last_name' => $lastName, 'gender' => $gender,
            'nationality_code' => 'CD', 'email' => $key.'@usk.test', 'email_verified_at' => now(), 'password' => $this->passwordHash]);
        $user->assignRole($role);

        return $user;
    }

    public function facultyStaff(string $key, Faculty $faculty): void
    {
        $staffRoles = ['dean' => 'male', 'vice-dean' => 'female', 'registrar' => 'male', 'admissions-officer' => 'female', 'finance-officer' => 'male'];
        $firstNames = [
            'dr' => ['Augustin', 'Béatrice', 'Clément', 'Francine', 'Pascal'],
            'med' => ['Gaston', 'Henriette', 'Dieudonné', 'Odette', 'Fiston'],
            'sp' => ['Hubert', 'Léonie', 'Placide', 'Joséphine', 'Serge'],
            'sspa' => ['Norbert', 'Angélique', 'Valentin', 'Bernadette', 'Didier'],
            'theo' => ['Emmanuel', 'Suzanne', 'Lambert', 'Rosalie', 'Trésor'],
        ];
        $surnames = [
            'dr' => ['Lukusa', 'Kabongo', 'Mulumba', 'Makiese', 'Mabiala'],
            'med' => ['Kanku', 'Musau', 'Mbuyamba', 'Luzolo', 'Nkulu'],
            'sp' => ['Katende', 'Ngoy', 'Lutumba', 'Banza', 'Nsenga'],
            'sspa' => ['Kabeya', 'Kambale', 'Malemba', 'Tshilombo', 'Mayamba'],
            'theo' => ['Mbala', 'Kasongo', 'Nlandu', 'Mwanza', 'Tshibanda'],
        ];
        foreach (array_keys($staffRoles) as $index => $role) {
            $staff = $this->create($role.'.'.$key, $firstNames[$key][$index], $surnames[$key][$index], $role, $staffRoles[$role]);
            $staff->academicFaculties()->attach($faculty->id);
        }
    }

    public function departmentStaff(string $key, AcademicDepartment $department): User
    {
        $identities = [
            'dpu' => ['Félix', 'Kisimba', 'Cécile', 'Kalonji'], 'dpr' => ['Mathieu', 'Bofala', 'Thérèse', 'Mubenga'],
            'scl' => ['Jacques', 'Yamba', 'Patricia', 'Mukendi'], 'sbm' => ['Éric', 'Lusamba', 'Mireille', 'Lubaki'],
            'epi' => ['Jean', 'Katumba', 'Esther', 'Kasongo'], 'sco' => ['Amos', 'Ilunga', 'Grâce', 'Mpoyi'],
            'soc' => ['André', 'Kabasele', 'Ruth', 'Mbayo'], 'adm' => ['Aimé', 'Lukau', 'Sylvie', 'Kitenge'],
            'the' => ['Benoît', 'Ngandu', 'Carine', 'Kambale'], 'rel' => ['Simon', 'Mbuyi', 'Solange', 'Muteba'],
        ];
        [$headName, $headSurname, $teacherName, $teacherSurname] = $identities[$key];
        $head = $this->create('department-head.'.$key, $headName, $headSurname, 'department-head');
        DB::table('department_staff')->insert(['user_id' => $head->id, 'department_id' => $department->id]);

        return $this->create('professeur.'.$key, $teacherName, $teacherSurname, 'professor', 'female');
    }

    /** A demonstration student: the address says the scenario (etudiant.paye, etudiant.echec, ...). */
    public function student(string $local, int $index): User
    {
        $names = ['Espoir', 'Grâce', 'Patrick', 'Esther', 'David', 'Sarah', 'Jonathan', 'Déborah', 'Christian', 'Ruth',
            'Nathan', 'Chantal', 'Moïse', 'Rachel', 'Junior', 'Noëlla', 'Michel', 'Marie', 'Josué', 'Hélène',
            'Gédéon', 'Merveille', 'Samuel', 'Divine', 'Héritier', 'Benie', 'Christophe', 'Plamedie', 'Fiston', 'Naomie'];
        $surnames = ['Mavungu', 'Kabeya', 'Tshibangu', 'Ilunga', 'Mbala', 'Mukendi', 'Kanku', 'Mbuyi', 'Kalonji', 'Tshimanga',
            'Lisanga', 'Lukusa', 'Malamba', 'Katende', 'Lubaki', 'Kasongo', 'Masengo', 'Lukoki', 'Banza', 'Ngoy'];
        $position = $index % count($names);

        return $this->create($local, $names[$position], $surnames[($index * 7 + 3) % count($surnames)], 'user', $position % 2 === 0 ? 'male' : 'female');
    }
}
