TinyMCE FlightPath Module
=========================

Though this module is included with the FlightPath software system, the editor itself
was not programmed by any member of the FlightPath production team.

For more information about the TinyMCE module, and to see its license information,
visit https://www.tiny.cloud

The bundled version is 8.12.0 (the complete, unmodified "tinymce" package from npm), used
under the terms of the GNU General Public License, version 2 or later.  See license.md in its folder.

To upgrade it:
  - Put the new version in its own folder in lib, with the version in the name, and delete the old folder.
  - Change TINYMCE_LIBRARY_FOLDER in tinymce.module.
  - Clear all caches.
