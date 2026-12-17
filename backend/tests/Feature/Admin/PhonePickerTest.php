<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\AlumniDetail;
use App\Livewire\Admin\Mentorship;
use App\Models\AlumniProfile;
use App\Models\Student;
use Livewire\Livewire;

/**
 * Staff phone boxes use the alumni app's country code picker, and whatever reaches the server is stored
 * as "+256700123456" when it can be read, so numbers typed by staff match numbers typed by alumni.
 */
class PhonePickerTest extends AdminTestCase
{
    public function test_staff_phone_boxes_are_country_code_pickers(): void
    {
        $profile = AlumniProfile::factory()->create();

        $this->actingAs($this->registrar())->get(route('admin.alumni.show', $profile))
            ->assertOk()
            ->assertSee('js/phone-input.js', false)
            ->assertSee('<label for="alumnus-phone">Phone</label>', false)
            ->assertSee("x-data=\"phoneInput({ id: 'alumnus-phone'", false)
            ->assertSee('x-modelable="value" wire:model="form.phone"', false)
            ->assertSee('x-modelable="value" wire:model="form.whatsapp_number"', false);

        $this->actingAs($this->registrar())->get(route('admin.mentorship'))
            ->assertSee('x-modelable="value" wire:model="phone"', false);
    }

    public function test_a_number_a_registrar_types_on_an_alumni_record_is_stored_with_its_country_code(): void
    {
        $profile = AlumniProfile::factory()->create();

        Livewire::actingAs($this->registrar())->test(AlumniDetail::class, ['profile' => $profile])
            ->set('form.phone', '0700 111 222')
            ->set('form.whatsapp_number', '+254 712 345 678')
            ->call('save')
            ->assertHasNoErrors();

        $profile->refresh();
        $this->assertSame('+256700111222', $profile->phone);
        $this->assertSame('+254712345678', $profile->whatsapp_number);
    }

    public function test_a_student_added_by_staff_gets_the_same_format(): void
    {
        Livewire::actingAs($this->registrar())->test(Mentorship::class)
            ->set('studentNumber', '2401600123')
            ->set('firstName', 'Grace')
            ->set('lastName', 'Amongin')
            ->set('phone', '0772 123 456')
            ->call('saveStudent')
            ->assertHasNoErrors();

        $this->assertSame('+256772123456', Student::sole()->phone);
    }
}
