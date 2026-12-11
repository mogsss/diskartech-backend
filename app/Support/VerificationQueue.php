<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

class VerificationQueue
{
    public const PROFILES = [
        'student' => ['studentProfile', 'student_name', 'student_school_name', ['school_id', 'coe', 'student_resume']],
        'employer' => ['employerProfile', 'hirer_name', 'employer_name', ['valid_id_path', 'employer_certificate_path']],
        'household' => ['householdProfile', 'household_name', 'household_name', ['valid_id_path']],
    ];

    public static function filterStatus(Builder $query, string $status): Builder
    {
        return $query->where(function (Builder $accounts) use ($status) {
            foreach (self::PROFILES as $role => [$relation, , , $documents]) {
                $accounts->orWhere(function (Builder $account) use ($role, $relation, $documents, $status) {
                    $account->where('role', $role)->where(function (Builder $account) use ($relation, $documents, $status) {
                        if ($status === 'incomplete') $account->whereDoesntHave($relation);
                        $account->orWhereHas($relation, function (Builder $profile) use ($documents, $status) {
                            if ($status === 'verified') {
                                $profile->where('isVerified', true);
                                return;
                            }
                            $profile->where(fn (Builder $profile) => $profile->where('isVerified', false)->orWhereNull('isVerified'));
                            if ($status === 'rejected') {
                                $profile->whereNotNull('rejection_reason')->where('rejection_reason', '!=', '');
                                return;
                            }
                            $profile->where(fn (Builder $profile) => $profile->whereNull('rejection_reason')->orWhere('rejection_reason', ''));
                            if ($status === 'pending') {
                                foreach ($documents as $field) $profile->whereNotNull($field)->where($field, '!=', '');
                            } else {
                                $profile->where(function (Builder $profile) use ($documents) {
                                    foreach ($documents as $field) $profile->orWhereNull($field)->orWhere($field, '');
                                });
                            }
                        });
                    });
                });
            }
        });
    }

}
