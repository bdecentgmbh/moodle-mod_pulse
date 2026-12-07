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

namespace pulseaddon_availability;

/**
 * Tests for the migration of the availability data of local_pulsepro.
 *
 * @package   pulseaddon_availability
 * @copyright 2026, bdecent gmbh bdecent.de
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class upgrade_test extends \advanced_testcase {
    /**
     * Creates the table local_pulsepro_availability of local_pulsepro, with availabletime as text.
     *
     * @return \xmldb_table
     */
    protected function create_legacy_table(): \xmldb_table {
        global $DB;

        $table = new \xmldb_table('local_pulsepro_availability');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '18', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('pulseid', XMLDB_TYPE_INTEGER, '18');
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '18');
        $table->add_field('status', XMLDB_TYPE_INTEGER, '2');
        $table->add_field('availabletime', XMLDB_TYPE_CHAR, '50');
        $table->add_field('first_reminder_status', XMLDB_TYPE_INTEGER, '2');
        $table->add_field('second_reminder_status', XMLDB_TYPE_INTEGER, '2');
        $table->add_field('first_reminder_time', XMLDB_TYPE_INTEGER, '18');
        $table->add_field('second_reminder_time', XMLDB_TYPE_INTEGER, '18');
        $table->add_field('recurring_reminder_time', XMLDB_TYPE_INTEGER, '18');
        foreach (['recurring_reminder_prevtime', 'invitation_users', 'first_users', 'second_users', 'recurring_users'] as $name) {
            $table->add_field($name, XMLDB_TYPE_TEXT);
        }
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $DB->get_manager()->create_table($table);

        return $table;
    }

    /**
     * The migration casts availabletime and can run more than once.
     *
     * @covers ::pulseaddon_availability_migrate_local_pulsepro
     * @return void
     */
    public function test_migrate_availability(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/pulse/addons/availability/db/upgrade.php');
        $this->resetAfterTest();

        $table = $this->create_legacy_table();
        try {
            $rows = [
                ['pulseid' => 1, 'userid' => 11, 'status' => 1, 'availabletime' => '1700000000'],
                ['pulseid' => 1, 'userid' => 12, 'status' => 1, 'availabletime' => '0'],
            ];
            $DB->insert_records('local_pulsepro_availability', $rows);

            pulseaddon_availability_migrate_local_pulsepro();
            pulseaddon_availability_migrate_local_pulsepro();

            $records = $DB->get_records('pulseaddon_availability', ['pulseid' => 1], 'userid', 'userid, availabletime');
            $this->assertCount(2, $records);
            $this->assertEquals(1700000000, $records[11]->availabletime);
            $this->assertEquals(0, $records[12]->availabletime);
        } finally {
            $DB->get_manager()->drop_table($table);
        }
    }
}
