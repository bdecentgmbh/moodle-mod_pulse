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
 * Pulse instance Presets feature test cases defined.
 *
 * @package   mod_pulse
 * @copyright 2021, bdecent gmbh bdecent.de
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_pulse;

/**
 * Pulse resource preset create and customize settings phpunit test cases defined.
 */
final class preset_test extends \advanced_testcase {
    /**
     * Preset instance data
     *
     * @var stdclass
     */
    public $preset;

    /**
     * Id of current preset.
     *
     * @var int
     */
    public $presetid;

    /**
     * Course instance data.
     *
     * @var stdclass
     */
    public $course;

    /**
     * Pulse instance Course context.
     *
     * @var \context
     */
    public $coursecontext;

    /**
     * Setup the course and admin user to test the presets.
     *
     * @return void
     */
    public function setUp(): void {
        global $CFG;

        parent::setUp();

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course(null, ['createsections' => true]);
        $this->coursecontext = \context_course::instance($this->course->id);
    }

    /**
     * Test case to insert method for presets, this function creates the default already defined presets
     * which is shipped with plugin source installation.
     * @covers ::pulse_create_presets
     * @return void
     */
    public function test_pulse_create_presets(): void {
        global $DB;

        // The installation creates the presets already, also on the command line. Start without them.
        $DB->delete_records('pulse_presets');
        \mod_pulse\preset::pulse_create_presets();

        $records = $DB->get_records('pulse_presets', null, 'id');
        $this->assertCount(3, $records);
        $this->assertEquals('Welcome Message', reset($records)->title);

        // Creating them again adds no duplicates.
        \mod_pulse\preset::pulse_create_presets();
        $this->assertEquals(3, $DB->count_records('pulse_presets'));
    }

    /**
     * Test the create pulse activity using the preset method apply and save with custom configurable params.
     * @covers ::apply_presets
     * @return void
     */
    public function test_apply_save_preset(): void {
        global $DB;
        \mod_pulse\preset::pulse_create_presets();
        $records = $DB->get_records('pulse_presets');
        $record = reset($records);

        $preset = new \mod_pulse\preset($record->id, $this->course->id, $this->coursecontext);
        $configdata = ['importmethod' => 'save', 'presetid' => $record->id, 'name' => 'Welcome Message'];
        $result = $preset->apply_presets($configdata);
        $result = json_decode($result);
        $courseurl = new \moodle_url('/course/view.php', ['id' => $this->course->id]);
        $this->assertEquals($courseurl, $result->url);

        $cm = $DB->get_record('pulse', ['id' => $result->pulseid]);
        $this->assertEquals('Welcome Message', $cm->name);
    }

    /**
     * A preset sets the forced language of the activity only for users who may force a language, as the activity form.
     * @covers ::filter_coursemodule_fields
     * @return void
     */
    public function test_filter_coursemodule_fields_lang(): void {
        global $DB;
        \mod_pulse\preset::pulse_create_presets();
        $presetid = $DB->get_field_sql('SELECT MIN(id) FROM {pulse_presets}');
        $preset = new \mod_pulse\preset($presetid, $this->course->id, $this->coursecontext);
        $configdata = ['lang' => 'en', 'visible' => 1, 'course' => 99];

        // The admin may force a language.
        $this->assertEquals(['lang' => 'en', 'visible' => 1], $preset->filter_coursemodule_fields($configdata));

        // A teacher without the capability may not.
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('moodle/course:setforcedlanguage', CAP_PROHIBIT, $roleid, $this->coursecontext->id);
        $this->setUser($teacher);
        $this->assertEquals(['visible' => 1], $preset->filter_coursemodule_fields($configdata));
    }

    /**
     * Test the create pulse activity using the preset method apply and customize with custom configurable params.
     * @covers ::customize_preset
     * @return void
     */
    public function test_apply_customize_preset(): void {
        global $DB;
        \mod_pulse\preset::pulse_create_presets();

        $records = $DB->get_records('pulse_presets');
        $record = reset($records);
        $customname = 'Welcome Message';
        $subject = 'Preset pulse subject - customize';
        $preset = new \mod_pulse\preset($record->id, $this->course->id, $this->coursecontext);

        $configdata = [
            'importmethod' => 'customize', 'presetid' => $record->id, 'name' => $customname, 'pulse_subject' => $subject,
        ];
        $moduleid = $DB->get_field('modules', 'id', ['name' => 'pulse']);
        $pageparams = [
            'section' => '1', 'add' => 'pulse', 'module' => $moduleid,
            'modulename' => 'pulse', 'id' => '', 'instance' => '', 'update' => 0,
        ];
        $preset->set_modformdata($pageparams);
        $result = $preset->apply_presets($configdata);
        $this->assertEquals($customname, $preset->pulseform->_form->_defaultValues['name']);
        $this->assertEquals($subject, $preset->pulseform->_form->_defaultValues['pulse_subject']);
    }

    /**
     * "Apply and Customize" leaves no restore controller that waits for a precheck, so the course can be deleted (PLS-1165).
     *
     * Moodle 5.3 refuses to delete a course with a pending backup or restore. All presets are checked: the Welcome Message
     * preset is an activity backup, the others are course backups.
     *
     * @covers ::import_presets
     * @return void
     */
    public function test_apply_customize_preset_leaves_no_pending_restore(): void {
        global $DB;
        \mod_pulse\preset::pulse_create_presets();

        $moduleid = $DB->get_field('modules', 'id', ['name' => 'pulse']);
        $pageparams = [
            'section' => '1', 'add' => 'pulse', 'module' => $moduleid,
            'modulename' => 'pulse', 'id' => '', 'instance' => '', 'update' => 0,
        ];
        $records = $DB->get_records('pulse_presets');
        $this->assertNotEmpty($records);
        foreach ($records as $record) {
            $preset = new \mod_pulse\preset($record->id, $this->course->id, $this->coursecontext);
            $preset->set_modformdata($pageparams);
            $preset->apply_presets(['importmethod' => 'customize', 'presetid' => $record->id, 'name' => $record->title]);
        }

        $this->assertEquals(count($records), $DB->count_records('backup_controllers', ['operation' => 'restore']));
        $this->assertEquals(0, $DB->count_records_select(
            'backup_controllers',
            'status >= :start AND status < :end',
            ['start' => \backup::STATUS_NEED_PRECHECK, 'end' => \backup::STATUS_FINISHED_ERR]
        ));
        if (method_exists('\backup_helper', 'is_async_pending_for_course')) {
            $this->assertFalse(\backup_helper::is_async_pending_for_course($this->course->id));
        }

        // Synchronous deletion, the asynchronous one would only queue a task.
        set_config('enablecourseasyncdeletion', 0, 'moodlecourse');
        $this->assertTrue(delete_course($this->course, false));
        $this->assertFalse($DB->record_exists('course', ['id' => $this->course->id]));
    }

    /**
     * The upgrade finishes the restore controllers that "Apply and Customize" left behind, and only those (PLS-1165).
     *
     * @covers ::finish_leftover_restore_controllers
     * @return void
     */
    public function test_finish_leftover_restore_controllers(): void {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

        \mod_pulse\preset::pulse_create_presets();
        $presetid = $this->get_welcome_presetid();
        $files = get_file_storage()->get_area_files(
            \context_system::instance()->id,
            'mod_pulse',
            'preset_template',
            $presetid,
            '',
            false
        );
        $file = reset($files);
        $controllers = [];
        // A leftover of "Apply and Customize" before the fix, and a restore of another directory with the same settings.
        foreach (['preset' => 'preset' . $presetid, 'other' => 'otherrestore'] as $key => $tempdir) {
            $backuptempdir = make_backup_temp_directory($tempdir);
            $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), $backuptempdir);
            $controller = new \restore_controller(
                $tempdir,
                $this->course->id,
                \backup::INTERACTIVE_NO,
                \backup::MODE_IMPORT,
                $USER->id,
                \backup::TARGET_CURRENT_ADDING
            );
            $controllers[$key] = $controller->get_restoreid();
            $controller->destroy();
        }
        $this->assertEquals(2, $DB->count_records('backup_controllers', ['status' => \backup::STATUS_NEED_PRECHECK]));

        $this->assertEquals(1, \mod_pulse\preset::finish_leftover_restore_controllers());

        $this->assertEquals(
            \backup::STATUS_FINISHED_OK,
            $DB->get_field('backup_controllers', 'status', ['backupid' => $controllers['preset']])
        );
        $this->assertEquals(
            \backup::STATUS_NEED_PRECHECK,
            $DB->get_field('backup_controllers', 'status', ['backupid' => $controllers['other']])
        );
        // Running it again changes nothing.
        $this->assertEquals(0, \mod_pulse\preset::finish_leftover_restore_controllers());
    }

    /**
     * Id of the Welcome Message preset.
     *
     * @return int
     */
    protected function get_welcome_presetid(): int {
        global $DB;
        return (int) $DB->get_field_select('pulse_presets', 'id', $DB->sql_like('title', ':title'), ['title' => 'Welcome Message']);
    }

    /**
     * The upgrade replaces a preset file that an earlier version shipped, and keeps one that an admin changed (PLS-1164).
     *
     * @covers ::update_outdated_preset_files
     * @return void
     */
    public function test_update_outdated_preset_files(): void {
        global $CFG, $DB;

        \mod_pulse\preset::pulse_create_presets();
        $fs = get_file_storage();
        $contextid = \context_system::instance()->id;
        $titlelike = $DB->sql_like('title', ':title');
        $presetid = (int) $DB->get_field_select('pulse_presets', 'id', $titlelike, ['title' => 'Welcome Message']);
        $filename = 'preset-welcome_message.mbz';
        $shippedhash = sha1_file($CFG->dirroot . '/mod/pulse/assets/' . $filename);
        $this->assertEquals($shippedhash, $fs->get_file($contextid, 'mod_pulse', 'preset_template', $presetid, '/', $filename)
            ->get_contenthash());

        // Nothing to replace on a new installation.
        $this->assertEquals(0, \mod_pulse\preset::update_outdated_preset_files());

        // Keep a second reference to the content of the shipped file. Otherwise deleting the preset file below removes the
        // content from the file directory, which is not reset after the test, and the presets of the next tests fail.
        $fs->create_file_from_pathname([
            'contextid' => $contextid, 'component' => 'mod_pulse', 'filearea' => 'phpunit_keep',
            'itemid' => 0, 'filepath' => '/', 'filename' => $filename,
        ], $CFG->dirroot . '/mod/pulse/assets/' . $filename);

        // A site that installed Pulse 2.7 R2 or earlier has the outdated file: the content of the file in R2.
        $outdated = $this->get_outdated_welcome_preset();
        $this->assertEquals('de096443f258fbfb033e3433dba15e37dde58875', sha1($outdated));
        $this->replace_preset_file($presetid, $filename, $outdated);
        $this->assertEquals(1, \mod_pulse\preset::update_outdated_preset_files());
        $file = $fs->get_file($contextid, 'mod_pulse', 'preset_template', $presetid, '/', $filename);
        $this->assertEquals($shippedhash, $file->get_contenthash());

        // A preset file that an admin changed is kept.
        $this->replace_preset_file($presetid, $filename, $outdated . 'changed');
        $this->assertEquals(0, \mod_pulse\preset::update_outdated_preset_files());
        $file = $fs->get_file($contextid, 'mod_pulse', 'preset_template', $presetid, '/', $filename);
        $this->assertEquals(sha1($outdated . 'changed'), $file->get_contenthash());
    }

    /**
     * Replace the stored file of a preset.
     *
     * @param int $presetid Preset id.
     * @param string $filename File name of the preset.
     * @param string $content New content.
     * @return void
     */
    protected function replace_preset_file(int $presetid, string $filename, string $content): void {
        $fs = get_file_storage();
        $contextid = \context_system::instance()->id;
        $fs->get_file($contextid, 'mod_pulse', 'preset_template', $presetid, '/', $filename)->delete();
        $fs->create_file_from_string([
            'contextid' => $contextid, 'component' => 'mod_pulse', 'filearea' => 'preset_template',
            'itemid' => $presetid, 'filepath' => '/', 'filename' => $filename,
        ], $content);
    }

    /**
     * The Welcome Message preset of Pulse 2.7 R2: the shipped file with the link to "http://{courseurl}".
     *
     * @return string Content of the preset file.
     */
    protected function get_outdated_welcome_preset(): string {
        global $CFG;
        return file_get_contents($CFG->dirroot . '/mod/pulse/tests/fixtures/preset-welcome_message-2.7r2.mbz');
    }
}
