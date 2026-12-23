<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Pulse instance test cases defined.
 *
 * @package   mod_pulse
 * @copyright 2021, bdecent gmbh bdecent.de
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_pulse;

/**
 * Pulse resource phpunit test cases defined.
 */
final class lib_test extends \advanced_testcase {
    /**
     * Course instance data
     *
     * @var stdclass
     */
    public $course;

    /**
     * Module instance data
     *
     * @var stdclass
     */
    public $module;

    /**
     * Course module instance data
     *
     * @var stdclass
     */
    public $cm;

    /**
     * Module intro content.
     *
     * @var string
     */
    public $intro = 'Pulse test notification';

    /**
     * Setup testing cases.
     *
     * @return void
     */
    public function setUp(): void {
        global $CFG;

        parent::setUp();

        $this->resetAfterTest();
        $this->setAdminUser();
        // Remove the output display of cron task.
        $CFG->mtrace_wrapper = 'mod_pulse_remove_mtrace_output';
        $this->course = $this->getDataGenerator()->create_course();
        $this->module = $this->getDataGenerator()->create_module('pulse', [
            'course' => $this->course->id, 'intro' => $this->intro,
        ], []);
        $this->cm = get_coursemodule_from_instance('pulse', $this->module->id);
    }

    /**
     * Test the pulse student test function to check it identifies the students.
     * @covers ::\mod_pulse\helper::pulse_user_isstudent
     * @return void
     */
    public function test_is_studentuser(): void {
        // Student.
        $user = self::getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($user);
        $result = \mod_pulse\helper::pulse_user_isstudent($this->cm->id);
        $this->assertTrue($result);

        // Editing teacher.
        $user = self::getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($user);
        $result = \mod_pulse\helper::pulse_user_isstudent($this->cm->id);
        $this->assertFalse($result);
    }

    /**
     * Test course students count based on sending notification.
     * @covers ::get_course_students
     * @return void
     */
    public function test_get_course_students(): void {
        $students[] = $this->getDataGenerator()->create_and_enrol($this->course, 'student', [
            'email' => 'student1@test.com',
            'username' => 'student1',
        ]);
        $students[] = $this->getDataGenerator()->create_and_enrol($this->course, 'student', [
            'email' => 'student2@test.com',
            'username' => 'student2',
        ]);

        $instance = new \stdclass();
        $instance->course = $this->course;
        $instance->pulse = $this->module;
        $instance->cm = $this->cm;
        // Before send message users count should be 2.
        $availableusers = \mod_pulse\helper::get_course_students($students, $instance);
        $this->assertEquals(2, count($availableusers));
        // Send notification.
        $this->send_message();
        $result = \mod_pulse\helper::pulseis_notified($students[0]->id, $this->module->id);
        if ($result) {
            $this->assertTrue($result);
        }
    }
    /**
     * Test the pulse fetch course senders for send notification.
     * @covers \mod_pulse\task\sendinvitation::find_user_sender
     * @return void
     */
    public function test_course_sender(): void {
        // Set force group mode.
        $course = $this->getDataGenerator()->create_course(['groupmode' => 1, 'groupmodeforce' => 1]);
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student', [
            'email' => 'testuser1@test.com', 'username' => 'testuser1',
        ]);
        $sender = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher', [
            'email' => 'sender1@test.com', 'username' => 'sender1',
        ]);
        $sender2 = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher', [
            'email' => 'sender2@test.com', 'username' => 'sender2',
        ]);
        $contacts = \mod_pulse\task\sendinvitation::get_sender($course->id);
        $coursecontact = $contacts->coursecontact;
        $this->assertEquals('sender1', $coursecontact->username);
        // Assign teacher sender2 and user in group.
        $groupid = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $this->getDataGenerator()->create_group_member(['userid' => $user, 'groupid' => $groupid]);
        $this->getDataGenerator()->create_group_member(['userid' => $sender2, 'groupid' => $groupid]);
        $contacts = \mod_pulse\task\sendinvitation::get_sender($course->id);
        $sender = \mod_pulse\task\sendinvitation::find_user_sender($contacts, $user->id);
        $this->assertEquals('sender2', $sender->username);
    }

    /**
     * Test the support user sends when no role has the sender capability (GitHub #43).
     * @covers \mod_pulse\task\sendinvitation::get_sender
     * @return void
     */
    public function test_course_sender_without_sender_roles(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $DB->delete_records('role_capabilities', ['capability' => 'mod/pulse:sender']);

        $contacts = \mod_pulse\task\sendinvitation::get_sender($this->course->id);
        $this->assertEmpty($contacts);
        $sender = \mod_pulse\task\sendinvitation::find_user_sender($contacts, $user->id);
        $this->assertEquals(\core_user::get_support_user()->id, $sender->id);
    }

    /**
     * Test pulse email placeholder filters function.
     * @covers ::update_emailvars
     * @return void
     */
    public function test_pulse_update_email_vars(): void {
        $user = $this->getDataGenerator()->create_user(['email' => 'testuser1@test.com', 'username' => 'testuser1']);
        $sender = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher', [
            'email' => 'sender1@test.com', 'username' => 'sender1',
        ]);
        $templatetext = "Mail to {User_Email} - mail from {Sender_Email} content";
        $subject = '';
        [$subject, $template] = \mod_pulse\helper::update_emailvars(
            $templatetext,
            $subject,
            $this->course,
            $user,
            $this->cm,
            $sender
        );
        $actualcontent = "Mail to testuser1@test.com - mail from sender1@test.com content";
        $this->assertEquals($actualcontent, $template);
    }

    /**
     * Test the course and enrolment date placeholders render date-only and date-time variants.
     * @covers ::update_emailvars
     * @return void
     */
    public function test_pulse_date_placeholders(): void {
        global $DB;

        $coursestart = make_timestamp(2026, 9, 17, 14, 30);
        $courseend = make_timestamp(2026, 12, 18, 16, 45);
        $enrolstart = make_timestamp(2026, 10, 1, 9, 15);
        $enrolend = make_timestamp(2026, 11, 30, 18, 0);

        $course = $this->getDataGenerator()->create_course(['startdate' => $coursestart, 'enddate' => $courseend]);
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student', null, 'manual', $enrolstart, $enrolend);
        $sender = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');

        $templatetext = "{Course_Startdate}|{Course_Enddate}|{Course_Startdatetime}|{Course_Enddatetime}|"
            . "{Enrolment_Startdate}|{Enrolment_Enddate}|{Enrolment_Startdatetime}|{Enrolment_Enddatetime}";
        [$subject, $template] = \mod_pulse\helper::update_emailvars(
            $templatetext,
            '',
            $course,
            $user,
            $this->cm,
            $sender
        );

        $expected = implode('|', [
            userdate($coursestart, get_string('strftimedate', 'langconfig')),
            userdate($courseend, get_string('strftimedate', 'langconfig')),
            userdate($coursestart),
            userdate($courseend),
            userdate($enrolstart, get_string('strftimedatefullshort', 'langconfig')),
            userdate($enrolend, get_string('strftimedatefullshort', 'langconfig')),
            userdate($enrolstart, get_string('strftimedatetimeshort', 'langconfig')),
            userdate($enrolend, get_string('strftimedatetimeshort', 'langconfig')),
        ]);
        $this->assertEquals($expected, $template);

        // Date-only placeholders must not contain the time of day.
        [$datesonly] = explode('|', $template, 3);
        $this->assertStringNotContainsString('2:30', $datesonly);

        // Empty course dates render blank, missing enrolment end date renders the placeholder string.
        $DB->set_field('course', 'enddate', 0, ['id' => $course->id]);
        $DB->set_field('user_enrolments', 'timeend', 0, ['userid' => $user->id]);
        $course = get_course($course->id);
        [$subject, $template] = \mod_pulse\helper::update_emailvars(
            "{Course_Enddate}|{Course_Enddatetime}|{Enrolment_Enddate}|{Enrolment_Enddatetime}",
            '',
            $course,
            $user,
            $this->cm,
            $sender
        );
        $empty = get_string('enrolmentemptyenddate', 'mod_pulse');
        $this->assertEquals("||{$empty}|{$empty}", $template);
    }

    /**
     * Test URL placeholders are replaced also when the editor stored them URL-encoded in a link.
     * @covers \mod_pulse\helper::update_emailvars
     * @return void
     */
    public function test_pulse_url_placeholder_in_link(): void {
        $user = $this->getDataGenerator()->create_user();
        [, $template] = \mod_pulse\helper::update_emailvars(
            '<a href="%7Bcourseurl%7D">Course</a>',
            '',
            $this->course,
            $user,
            $this->cm,
            $user
        );
        $courseurl = new \moodle_url('/course/view.php', ['id' => $this->course->id]);
        $this->assertStringContainsString('href="' . $courseurl->out(false) . '"', $template);
    }

    /**
     * Test the completion records stay while the user is still enrolled with another method.
     * @covers \mod_pulse\eventobserver::user_enrolment_deleted
     * @return void
     */
    public function test_user_enrolment_deleted_other_enrolment(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $selfplugin = enrol_get_plugin('self');
        $selfinstance = $DB->get_record('enrol', ['courseid' => $this->course->id, 'enrol' => 'self'], '*', MUST_EXIST);
        $selfplugin->enrol_user($selfinstance, $user->id);
        $record = ['userid' => $user->id, 'pulseid' => $this->module->id, 'selfcompletion' => 1, 'timemodified' => time()];
        $DB->insert_record('pulse_completion', $record);

        // Removing one of two enrolments keeps the records.
        $selfplugin->unenrol_user($selfinstance, $user->id);
        $this->assertTrue($DB->record_exists('pulse_completion', ['userid' => $user->id, 'pulseid' => $this->module->id]));

        // Removing the last enrolment deletes them.
        $manualinstance = $DB->get_record('enrol', ['courseid' => $this->course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        enrol_get_plugin('manual')->unenrol_user($manualinstance, $user->id);
        $this->assertFalse($DB->record_exists('pulse_completion', ['userid' => $user->id, 'pulseid' => $this->module->id]));
    }

    /**
     * Send messages.
     * @covers ::pulse_cron_task
     * @return void
     */
    public function send_message() {
        $this->preventResetByRollback();
        $slink = $this->redirectMessages();
        // Setup adhoc task to send notifications.
        \mod_pulse\task\notify_users::pulse_cron_task(false);
        // Check adhock task count.
        $tasklist = \core\task\manager::get_adhoc_tasks('mod_pulse\task\sendinvitation');
        // ...cron_run_adhoc_tasks(time());.
        // Run all adhoc task to send notification.
        \phpunit_util::run_all_adhoc_tasks();
        $messages = $slink->get_messages();
        return ['tasklist' => $tasklist, 'messages' => $messages];
    }

    /**
     * Test pulse sends the message for enrolled users.
     * @covers ::send_message
     * @return void
     */
    public function test_pulse_sending_messages(): void {
        global $CFG, $DB;
        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student', [
            'email' => 'testuser2@test.com',
            'username' => 'testuser2',
        ]);
        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student', [
            'email' => 'testuser3@test.com',
            'username' => 'testuser3',
        ]);
        $sender = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher', [
            'email' => 'sender2@test.com',
            'username' => 'sender2',
        ]);
        $task = $this->send_message();
        $tasklist = $task['tasklist'];
        $messages = $task['messages'];
        // List of task assinged for mod_pulse in adhoc.
        $this->assertEquals(1, count($tasklist));

        if ($messages) {
            // Notified users count.
            $this->assertEquals(2, count($messages));
        }

        $message = reset($messages);
        $fullmessage = $message->fullmessage ?? '';
        if (!empty($fullmessage)) {
            // Check the message body is same as intro content.
            $this->assertEquals($this->intro, $fullmessage);
        }
    }

    /**
     * Test the invitations return to the cron user after each recipient (GitHub #72, #60).
     *
     * @covers \mod_pulse\task\sendinvitation::send_notification
     * @return void
     */
    public function test_pulse_sending_restores_user(): void {
        global $USER;
        $this->getDataGenerator()->create_and_enrol($this->course, 'student', ['username' => 'student1']);
        $this->getDataGenerator()->create_and_enrol($this->course, 'student', ['username' => 'student2']);
        $adminid = $USER->id;
        // Mark the students as available, invitations are only sent to available users.
        (new \pulseaddon_availability\task\availabletime())->execute();
        \phpunit_util::run_all_adhoc_tasks();

        $task = $this->send_message();

        $this->assertCount(2, $task['messages']);
        // The placeholders of the next recipient must not be built as the previous recipient.
        $this->assertEquals($adminid, $USER->id);
    }

    /**
     * test_pulse_different_message
     * @covers ::pulse_different_message
     * @return void
     */
    public function test_pulse_different_message(): void {
        global $CFG;
        $this->setAdminUser();

        $this->course = $this->getDataGenerator()->create_course();
        $pulsegenerator = $this->getDataGenerator()->get_plugin_generator('mod_pulse');
        $draftitemid = file_get_submitted_draft_itemid('pulse_content');
        $instancemessage = ['itemid' => $draftitemid, 'text' => 'Different content test pulse', 'format' => 1];
        $subject = 'Test pulse - subject content';
        $this->module = $pulsegenerator->create_instance([
            'course' => $this->course->id,
            'diff_pulse' => 1,
            'pulse_content_editor' => $instancemessage,
            'pulse_subject' => $subject,
        ], []);
        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student', [
            'email' => 'testuser2@test.com', 'username' => 'testuser2',
        ]);
        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student', [
            'email' => 'testuser2@test.com', 'username' => 'testuser3',
        ]);
        $sender = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher', [
            'email' => 'sender2@test.com', 'username' => 'sender2',
        ]);
        $task = $this->send_message();
        $messages = $task['messages'];
        $message = reset($messages);
        $fullmessage = $message->fullmessage ?? '';
        if (!empty($fullmessage)) {
            $this->assertEquals($instancemessage['text'], $fullmessage);
        }
    }

    /**
     * Test the notifications are send to inactive users enrolments.
     * @covers ::send_message
     * @return void
     */
    public function test_user_inactive_enrolment(): void {
        $timestart = strtotime('+1 day');
        $timeend = strtotime('-1 day');

        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student', [
            'email' => 'testuser1@test.com', 'username' => 'testuser1',
        ]);

        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student', [
            'email' => 'testuser2@test.com', 'username' => 'testuser2',
        ], 'manual', $timestart);

        $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student', [
            'email' => 'testuser2@test.com', 'username' => 'testuser3',
        ], 'manual', '', $timeend);

        $task = $this->send_message();
        $messages = $task['messages'];
        if ($messages) {
            $this->assertCount(1, $messages);
        }
    }

    /**
     * Test the user placeholders render dates and the language readable.
     * @covers ::update_emailvars
     * @return void
     */
    public function test_pulse_user_placeholders_readable(): void {
        global $DB;

        $firstaccess = make_timestamp(2026, 4, 20, 8, 15);
        $user = $this->getDataGenerator()->create_user(['lang' => 'en']);
        $DB->set_field('user', 'firstaccess', $firstaccess, ['id' => $user->id]);
        $user = \core_user::get_user($user->id);
        $sender = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');

        $templatetext = "{User_Firstaccess}|{User_Lang}";
        $language = get_string_manager()->get_list_of_translations()['en'];
        $expected = implode('|', [userdate($firstaccess), $language]);

        [$subject, $template] = \mod_pulse\helper::update_emailvars(
            $templatetext,
            '',
            $this->course,
            $user,
            $this->cm,
            $sender
        );
        $this->assertEquals($expected, $template);
        // The record of the caller keeps the timestamp.
        $this->assertEquals($firstaccess, $user->firstaccess);
    }
}

/**
 * Prevent display the output on cron task of mod pulse send messages.
 *
 * @param  mixed $string Message.
 * @param  mixed $eol
 * @return void
 */
function mod_pulse_remove_mtrace_output($string, $eol) {
    return 0;
}
