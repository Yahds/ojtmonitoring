# Shared markup

The HTML both apps must print for the shared pieces. The adviser app prints them with Pug
(`adviser/ojt-monitoring-files/partials/components.pug`, `partials/flash.pug`), the student app with PHP
(`student/src/components.php`, `student/src/views/flash.php`).

`adviser/tests/shared-markup.test.js` and `student/tests/SharedMarkupTest.php` render each piece with the
inputs in the comment at the top of each file and check the result matches. Spaces between tags and the
comments are ignored.

`escaping.html` proves both apps escape text the same way. Both apps also refuse an Undo action that is
not a path on this site and pop-up attributes that are not `data-…`; the tests check that too.

Change a file here first, then both apps, so the tests stay green.
