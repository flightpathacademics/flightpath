
$(document).ready(function() {
  
  
  
  // On startup, let's init tinymce.
  
  
  /*
  tinyMCE.init(
      {
         //mode                            : "textareas",
         mode                            : "specific_textareas",
         editor_selector                 : "html-editor",                  
         theme_advanced_buttons1         : "bold,italic,underline," +
                                           "strikethrough,forecolor,backcolor," +
                                           "separator,undo,redo,separator," +
                                           "justifyleft,justifycenter,separator",
         theme_advanced_buttons1_add     : "cut,copy,paste,separator,bullist,numlist,outdent,indent,separator,code,link,unlink",
         theme_advanced_buttons2         : "",
         theme_advanced_buttons3         : "",
         theme_advanced_toolbar_location : "top",
         width                           : "100%",
         theme_advanced_statusbar_location : "",
         content_css                     : FlightPath.settings.tinymceModulePath + "/css/tinymce.css",
         theme_advanced_toolbar_align    : "left",
         extended_valid_elements         : "hr[class|width|size|noshade]," +
                                           "font[face|size|color|style]," +
                                           "span[class|align|style]"
      });
  */
  
  
    var toolbar = FlightPath.settings.tinymceToolbar;
  
    $('.html-editor').each(function() {
      tinymce.init({
        target: this,
        license_key: 'gpl',  // We use TinyMCE under the terms of the GPL.  Without this, the editor is disabled.
        height: Math.max(this.offsetHeight, 250),  // The same as the textarea.  Otherwise, it is always at least 400.
        resize: true,
        elementpath: false,
        menubar: false,
        skin: 'oxide',
        statusbar: true,
        toolbar_mode: 'wrap',
        browser_spellcheck: true,
        plugins: 'lists link',
        toolbar: toolbar,

        // Underline with a <u> tag, since filter_markup() removes styles.  The second one is for text which was underlined
        // before this was added.
        formats: {
          underline: [
            { inline: 'u' },
            { inline: 'span', styles: { textDecoration: 'underline' }, exact: true }
          ]
        },

        branding: false

      });
    });
  
  
});