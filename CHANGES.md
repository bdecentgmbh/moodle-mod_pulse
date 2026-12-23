# Changelog

The release workflow takes the notes of a release from the section `## <release> (<version>)`, where `<release>`
and `<version>` are `$plugin->release` and `$plugin->version` in version.php. R releases keep `$plugin->release` (tag
`v2.7-r3` with release `2.7`), so from R2 on the heading names the R: `## 2.7 R3 (<version>)`. Add the changes of a
new release at the top of the file before publishing it.

## 2.7 R3 (2026112501)

- PLS-1143: Security hardening
- PLS-1112, PLS-1028: Moodle 5.2 and 5.3 support; Moodle 4.5 or later is required
- PLS-1112: The last access filter of the approval table failed on Moodle 5.3
- PLS-1053: New placeholders: start date and end date without times; the course and enrolment date placeholders show the date only, the new date-time variants also the time (#68)
- PLS-1010: Exception "cannotviewcategory" when calling update_emailvars() (#60, #65)
- PLS-1144: Invitations: the placeholders of a recipient were built as the previous recipient, which could fail with "cannotviewcategory" (#72)
- PLS-1146: Adding a Pulse activity failed when no role had the capability mod/pulse:sender (#43)
- PLS-1147: The activity settings failed with themes that use another icon system than FontAwesome (#21)
- PLS-1148: The link to the course in the welcome preset was wrong (#3). Upgraded sites get the corrected preset unless an admin has changed it (PLS-1164)
- PLS-1165: On Moodle 5.3, a course could not be deleted after "Apply and Customize" of a preset; the upgrade repairs affected courses
- PLS-1137: The invitation task logged a warning for hidden courses and activities, for courses that have not started or have ended, and for deleted activities
- PLS-1030: "Completion when available" did not complete the activity for all users it was available to
- PLS-1018: Deleting one of several enrolments of a user deleted their Pulse completion
- Placeholders for URLs did not work in links, and placeholders of profile fields with upper case short names stayed empty
- PLS-849: Activities with access restrictions sent no invitations
- PLS-1092, PLS-1093: The availability tasks no longer block on the same users and deadlock when an activity is edited
- PLS-1105: Upgrades from Pulse 1.x stopped with "Cannot downgrade pulseaddon_availability"
- PLS-1106: Installations and upgrades on the command line created no presets
- PLS-1071: The users per task limit was read from the wrong config component; it is now the setting "Limit users per task" of Pulse Pro
