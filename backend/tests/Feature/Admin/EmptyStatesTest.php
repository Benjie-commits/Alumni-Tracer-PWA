<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\ActivityLogs;
use App\Livewire\Admin\EventPostings;
use App\Livewire\Admin\JobPostings;
use App\Livewire\Admin\Notifications;
use App\Livewire\Admin\VerificationEnquiries;
use App\Livewire\Admin\VerificationQueue;
use Livewire\Livewire;

/**
 * Empty pages say what happens next or what to do, not just "nothing here".
 */
class EmptyStatesTest extends AdminTestCase
{
    public function test_an_empty_verification_queue_explains_when_people_appear(): void
    {
        Livewire::actingAs($this->registrar())->test(VerificationQueue::class)
            ->assertSee("You're up to date.", false)
            ->assertSee("can't be matched to the Registrar's records", false)
            ->assertDontSee('🎓');
    }

    public function test_empty_enquiry_tabs_point_to_the_public_verify_page(): void
    {
        Livewire::actingAs($this->registrar())->test(VerificationEnquiries::class)
            ->assertSee('No employer is waiting for an answer.')
            ->assertSee(route('verify.show'))
            ->set('tab', 'resolved')
            ->assertSee('Enquiries you mark as dealt with')
            ->set('tab', 'log')
            ->assertSee('No one has checked a degree yet.');
    }

    public function test_the_activity_log_only_blames_the_filters_when_a_filter_is_set(): void
    {
        $page = Livewire::actingAs($this->ictAdmin())->test(ActivityLogs::class);

        $page->assertSee('Nothing recorded yet.')->assertDontSee('Nothing matches these filters');

        $page->set('action', 'staff.created')->assertSee('Nothing matches these filters');
    }

    public function test_the_test_message_hint_is_only_shown_to_staff_who_can_send_one(): void
    {
        Livewire::actingAs($this->ictAdmin())->test(Notifications::class)
            ->assertSee('No messages sent yet.')
            ->assertSee('send a test message above');

        Livewire::actingAs($this->registrar())->test(Notifications::class)
            ->assertSee('No messages sent yet.')
            ->assertDontSee('send a test message above');

        Livewire::actingAs($this->registrar())->test(Notifications::class)
            ->set('status', 'failed')
            ->assertSee('No messages match these filters.');
    }

    public function test_empty_jobs_and_events_lists_point_to_the_form_above_them(): void
    {
        Livewire::actingAs($this->registrar())->test(EventPostings::class)->assertSee('No events yet. Fill in');
        Livewire::actingAs($this->registrar())->test(JobPostings::class)->assertSee('No postings yet. Fill in');
    }
}
