<?php

namespace App\Livewire\Admin;

use App\Enums\EmploymentStatus;
use App\Enums\FurtherStudyStatus;
use App\Enums\NotificationChannel;
use App\Livewire\Admin\Concerns\AuthorizesStaff;
use App\Models\AlumniProfile;
use App\Models\Programme;
use App\Support\Audit;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::admin')]
#[Title('Alumnus record')]
class AlumniDetail extends Component
{
    use AuthorizesStaff;

    private const FIELDS = [
        'student_number', 'first_name', 'other_names', 'last_name', 'gender', 'date_of_birth',
        'programme_id', 'graduation_year', 'graduation_date', 'class_of_award',
        'email', 'phone', 'whatsapp_number', 'country', 'city',
        'employment_status', 'further_study_status', 'further_study_institution', 'further_study_programme',
    ];

    /** Withheld from read-only staff. */
    private const PERSONAL_FIELDS = ['date_of_birth', 'email', 'phone', 'whatsapp_number'];

    public AlumniProfile $profile;

    /** @var array<string, mixed> */
    public array $form = [];

    public bool $saved = false;

    public function mount(AlumniProfile $profile): void
    {
        $this->profile = $profile;
        $this->fillForm();
    }

    #[Computed]
    public function canEdit(): bool
    {
        return auth()->user()->canManageRecords();
    }

    public function save(): void
    {
        $this->authorizeManager();
        $this->saved = false;

        $this->form['student_number'] = \App\Support\StudentNumber::normalise($this->form['student_number'] ?? '');

        $validated = $this->validate([
            'form.student_number' => ['nullable', 'string', 'max:64', \App\Support\StudentNumber::rule(),Rule::unique('alumni_profiles', 'student_number')->ignore($this->profile->id)],
            'form.first_name' => ['required', 'string', 'max:255'],
            'form.other_names' => ['nullable', 'string', 'max:255'],
            'form.last_name' => ['required', 'string', 'max:255'],
            'form.gender' => ['nullable', Rule::in(['male', 'female', 'other'])],
            'form.date_of_birth' => ['nullable', 'date', 'before:today'],
            'form.programme_id' => ['nullable', 'integer', 'exists:programmes,id'],
            'form.graduation_year' => ['nullable', 'integer', 'between:1950,'.((int) date('Y') + 1)],
            'form.graduation_date' => ['nullable', 'date'],
            'form.class_of_award' => ['nullable', 'string', 'max:64'],
            // For a registered alumnus this is also their sign-in email: required, and not another account's.
            'form.email' => $this->profile->user_id
                ? ['required', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($this->profile->user_id)]
                : ['nullable', 'email:rfc', 'max:255'],
            'form.phone' => ['nullable', 'string', 'regex:/^\+?[0-9][0-9\s\-]{6,19}$/'],
            'form.whatsapp_number' => ['nullable', 'string', 'regex:/^\+?[0-9][0-9\s\-]{6,19}$/'],
            'form.country' => ['nullable', 'string', 'max:100'],
            'form.city' => ['nullable', 'string', 'max:100'],
            'form.employment_status' => ['nullable', Rule::enum(EmploymentStatus::class)],
            'form.further_study_status' => ['nullable', Rule::enum(FurtherStudyStatus::class)],
            'form.further_study_institution' => ['nullable', 'string', 'max:255'],
            'form.further_study_programme' => ['nullable', 'string', 'max:255'],
        ], [
            'form.phone.regex' => 'Enter a valid phone number, e.g. +256700000000.',
            'form.whatsapp_number.regex' => 'Enter a valid WhatsApp number, e.g. +256700000000.',
            'form.email.required' => 'This alumnus signs in with their email, so it cannot be left empty.',
            'form.email.unique' => 'Another account already uses this email.',
        ])['form'];

        foreach (['phone', 'whatsapp_number'] as $field) {
            if (array_key_exists($field, $validated)) {
                $validated[$field] = PhoneNumber::tidy($validated[$field]);
            }
        }

        DB::transaction(function () use ($validated) {
            // Empty inputs arrive as '' but the columns want NULL.
            $this->profile->fill(array_map(fn ($v) => $v === '' ? null : $v, $validated))->save();
            $changed = Audit::changesOf($this->profile);

            // The contact email of a registered alumnus is also their sign-in email: keep the two together,
            // as the alumni app does, so the alumnus is not left signing in with an address nobody can see.
            $user = $this->profile->user;
            $signInEmailChanged = false;
            if ($user && $this->profile->email && $user->email !== $this->profile->email) {
                $user->update(['email' => $this->profile->email]);
                $signInEmailChanged = true;
            }

            if ($changed !== [] && $changed !== ['updated_at']) {
                Audit::record('alumni.updated', $this->profile, $changed, $signInEmailChanged ? ['sign_in_email_changed' => true] : []);
            }
        });

        // Staff edits deliberately do not touch profile_updated_at: that timestamp means "the
        // alumnus themselves confirmed this", which is what the freshness nudges rely on.
        $this->fillForm();
        $this->saved = true;
    }

    public function resetForm(): void
    {
        $this->fillForm();
        $this->saved = false;
        $this->resetErrorBag();
    }

    private function fillForm(): void
    {
        $this->profile->refresh();

        // $form is sent to the browser with every response, so read-only viewers (QA/Deans) must
        // never receive personal contact details or dates of birth, even in fields the page hides.
        $fields = $this->canEdit
            ? self::FIELDS
            : array_values(array_diff(self::FIELDS, self::PERSONAL_FIELDS));

        $this->form = collect($fields)->mapWithKeys(function (string $field) {
            $value = $this->profile->{$field};

            return [$field => match (true) {
                $value instanceof \BackedEnum => $value->value,
                $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
                default => $value ?? '',
            }];
        })->all();
    }

    public function render()
    {
        $this->profile->loadMissing('programme.department.school', 'user.role', 'employmentRecords', 'verifier');

        return view('livewire.admin.alumni-detail', [
            'programmes' => Programme::query()->with('department.school')->orderBy('name')->get(),
            'employmentStatuses' => EmploymentStatus::cases(),
            'furtherStudyStatuses' => FurtherStudyStatus::cases(),
            // Where this person stands with each survey (status only: their answers are in the survey screens).
            'invitations' => $this->profile->surveyInvitations()->with('cycle')->orderBy('due_at')->get(),
            'messagingStopped' => $this->profile->hasOptedOut(NotificationChannel::Sms) && $this->profile->hasOptedOut(NotificationChannel::Whatsapp),
            // Who looked for this person by hand, and what they found (managers only: it is about a named person).
            'checks' => $this->canEdit ? $this->profile->followUpChecks()->with('checker:id,name')->latest('id')->limit(5)->get() : collect(),
        ]);
    }

    /**
     * Staff can record "this person asked me to stop messaging them" (e.g. by phone or in person),
     * or turn messages back on at their request. It applies to SMS and WhatsApp together.
     */
    public function toggleMessaging(): void
    {
        $this->authorizeManager();

        $stopped = $this->profile->hasOptedOut(NotificationChannel::Sms) && $this->profile->hasOptedOut(NotificationChannel::Whatsapp);

        $this->profile->setOptOut(null, ! $stopped);
        $this->profile->save();
        Audit::record($stopped ? 'alumni.messaging_resumed' : 'alumni.messaging_stopped', $this->profile);
    }
}
