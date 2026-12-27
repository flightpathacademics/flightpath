<?php

/**
 * Tests the FlightPath render and form API helpers.
 */
class RenderTest extends FlightPathTestCase
{
  /**
   * Verifies that fp_render_element() renders plain markup without the
   * normal form-element wrappers.
   */
  public function testRenderElementRendersMarkup()
  {
    $html = fp_render_element('message', [
      'type' => 'markup',
      'value' => '<p>Hello world</p>',
    ]);

    $this->assertStringContainsString('<p>Hello world</p>', $html);
    $this->assertStringContainsString('markup-element', $html);
  }

  /**
   * Verifies that markup_no_wrappers returns the value directly without
   * adding the normal wrapper elements.
   */
  public function testRenderElementRendersMarkupWithoutWrappers()
  {
    $html = fp_render_element('message', [
      'type' => 'markup_no_wrappers',
      'value' => '<span>Hello</span>',
    ]);

    $this->assertSame('<span>Hello</span>', $html);
  }

  /**
   * Verifies that text fields receive the expected input element, machine
   * readable ID, value, size, and maxlength attributes.
   */
  public function testRenderElementRendersTextfield()
  {
    $html = fp_render_element('first_name', [
      'type' => 'textfield',
      'label' => 'First Name',
      'value' => 'Richard',
      'size' => 30,
      'maxlength' => 100,
    ]);

    $this->assertStringContainsString('<label>First Name</label>', $html);
    $this->assertStringContainsString("type='text'", $html);
    $this->assertStringContainsString("name='first_name'", $html);
    $this->assertStringContainsString("value='Richard'", $html);
    $this->assertStringContainsString("size='30'", $html);
    $this->assertStringContainsString("maxlength='100'", $html);
  }

  /**
   * Verifies that text field values are HTML-escaped before being placed
   * into the value attribute.
   */
  public function testRenderElementEscapesTextfieldValue()
  {
    $html = fp_render_element('name', [
      'type' => 'textfield',
      'value' => '"<script>alert(1)</script>',
    ]);

    $this->assertStringContainsString('&quot;&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    $this->assertStringNotContainsString('<script>', $html);
  }

  /**
   * Verifies that a required text field displays the required asterisk.
   */
  public function testRenderElementDisplaysRequiredAsterisk()
  {
    $html = fp_render_element('email', [
      'type' => 'textfield',
      'label' => 'Email',
      'required' => TRUE,
    ]);

    $this->assertStringContainsString("<span class='form-required-ast'>*</span>", $html);
    $this->assertStringContainsString('<label>', $html);
    $this->assertStringContainsString('Email', $html);
  }

  /**
   * Verifies that hidden and value elements are rendered as hidden inputs
   * and retain their respective data-type values.
   */
  public function testRenderElementRendersHiddenAndValueElements()
  {
    $hidden = fp_render_element('token', [
      'type' => 'hidden',
      'value' => 'abc123',
    ]);

    $value = fp_render_element('protected_value', [
      'type' => 'value',
      'value' => 'expected',
    ]);

    $this->assertStringContainsString("type='hidden'", $hidden);
    $this->assertStringContainsString("name='token'", $hidden);
    $this->assertStringContainsString("value='abc123'", $hidden);
    $this->assertStringContainsString("data-type='hidden'", $hidden);

    $this->assertStringContainsString("name='protected_value'", $value);
    $this->assertStringContainsString("value='expected'", $value);
    $this->assertStringContainsString("data-type='value'", $value);
  }


  /**
   * A hidden element with a zero value must keep "0" (e.g. alerts exclude_advisor),
   * otherwise it posts '' and strict-mode MySQL rejects it for integer columns.
   */
  public function testRenderElementHiddenKeepsZeroValue()
  {
    $str0 = fp_render_element('exclude_advisor', ['type' => 'hidden', 'value' => '0']);
    $int0 = fp_render_element('exclude_advisor', ['type' => 'hidden', 'value' => 0]);
    $null = fp_render_element('exclude_advisor', ['type' => 'hidden', 'value' => NULL]);

    $this->assertStringContainsString("value='0'", $str0);
    $this->assertStringContainsString("value='0'", $int0);
    $this->assertStringContainsString("value=''", $null);
  }



  /**
   * Verifies that a checkbox renders its checked state based on its value.
   */
  public function testRenderElementRendersCheckbox()
  {
    $checked = fp_render_element('enabled', [
      'type' => 'checkbox',
      'label' => 'Enabled',
      'value' => TRUE,
    ]);

    $unchecked = fp_render_element('enabled', [
      'type' => 'checkbox',
      'label' => 'Enabled',
      'value' => FALSE,
    ]);

    $this->assertStringContainsString("type='checkbox'", $checked);
    $this->assertStringContainsString("value='1'", $checked);
    $this->assertStringContainsString('checked=checked', $checked);

    $this->assertStringContainsString("type='checkbox'", $unchecked);
    $this->assertStringNotContainsString('checked=checked', $unchecked);
  }

  /**
   * Verifies that select elements include the default Please select option
   * unless no_please_select is enabled.
   */
  public function testRenderElementRendersSelect()
  {
    $html = fp_render_element('color', [
      'type' => 'select',
      'label' => 'Color',
      'value' => 'blue',
      'options' => [
        'red' => 'Red',
        'blue' => 'Blue',
      ],
    ]);

    $this->assertStringContainsString("<select name='color'", $html);
    $this->assertStringContainsString('- Please select -', $html);
    $this->assertStringContainsString("<option value='red' >Red</option>", $html);
    $this->assertStringContainsString("<option value='blue' selected>Blue</option>", $html);
  }

  /**
   * Verifies that no_please_select suppresses the automatically generated
   * Please select option.
   */
  public function testRenderElementCanHidePleaseSelect()
  {
    $html = fp_render_element('color', [
      'type' => 'select',
      'options' => [
        'red' => 'Red',
        'blue' => 'Blue',
      ],
      'no_please_select' => TRUE,
    ]);

    $this->assertStringNotContainsString('- Please select -', $html);
    $this->assertStringContainsString("<option value='red' >Red</option>", $html);
  }

  /**
   * Verifies that select elements support one level of option groups.
   */
  public function testRenderElementRendersSelectOptionGroups()
  {
    $html = fp_render_element('course', [
      'type' => 'select',
      'options' => [
        'Fall' => [
          '101' => 'Introduction',
          '201' => 'Intermediate',
        ],
      ],
    ]);

    $this->assertStringContainsString("<optgroup label='Fall'>", $html);
    $this->assertStringContainsString("<option value='101' >Introduction</option>", $html);
    $this->assertStringContainsString("<option value='201' >Intermediate</option>", $html);
  }

  /**
   * Verifies that radio elements mark the matching scalar value as checked.
   */
  public function testRenderElementRendersRadios()
  {
    $html = fp_render_element('status', [
      'type' => 'radios',
      'value' => 'active',
      'options' => [
        'active' => 'Active',
        'inactive' => 'Inactive',
      ],
    ]);

    $this->assertStringContainsString("type='radio'", $html);
    $this->assertStringContainsString("value='active' checked=checked", $html);
    $this->assertStringContainsString("value='inactive'", $html);
  }

  /**
   * Verifies that multiple checkboxes use array-style field names and mark
   * matching values as checked.
   */
  public function testRenderElementRendersCheckboxes()
  {
    $html = fp_render_element('permissions', [
      'type' => 'checkboxes',
      'value' => [
        'read' => 'read',
      ],
      'options' => [
        'read' => 'Read',
        'write' => 'Write',
      ],
    ]);

    $this->assertStringContainsString("type='checkbox'", $html);
    $this->assertStringContainsString("name='permissions[read]'", $html);
    $this->assertStringContainsString("value='read' checked=checked", $html);
    $this->assertStringContainsString("name='permissions[write]'", $html);
  }

  /**
   * Verifies that file elements always receive [] in their name, as required
   * by the FlightPath upload handling.
   */
  public function testRenderElementRendersFileInputAsArray()
  {
    $html = fp_render_element('document', [
      'type' => 'file',
    ]);

    $this->assertStringContainsString("type='file'", $html);
    $this->assertStringContainsString("name='document[]'", $html);
  }

  /**
   * Verifies that submit elements are rendered with their supplied value.
   */
  public function testRenderElementRendersSubmitButton()
  {
    $html = fp_render_element('submit', [
      'type' => 'submit',
      'value' => 'Save',
    ]);

    $this->assertStringContainsString("type='submit'", $html);
    $this->assertStringContainsString("name='submit'", $html);
    $this->assertStringContainsString("value='Save'", $html);
  }

  /**
   * Verifies that do_not_render suppresses the element completely.
   */
  public function testRenderElementDoesNotRenderDoNotRenderElements()
  {
    $html = fp_render_element('secret', [
      'type' => 'do_not_render',
      'value' => 'Should not appear',
    ]);

    $this->assertEmpty($html);
  }

  /**
   * Verifies that render arrays are ordered by ascending weight while
   * preserving the keys used to identify their elements.
   */
  public function testRenderArrayOrdersElementsByWeight()
  {
    $render_array = [
      'third' => [
        'type' => 'markup',
        'value' => 'THIRD',
        'weight' => 20,
      ],
      'first' => [
        'type' => 'markup',
        'value' => 'FIRST',
        'weight' => -10,
      ],
      'second' => [
        'type' => 'markup',
        'value' => 'SECOND',
        'weight' => 5,
      ],
      '#id' => 'render_order_test',
    ];

    $html = fp_render_content($render_array, FALSE);

    $first_position = strpos($html, 'FIRST');
    $second_position = strpos($html, 'SECOND');
    $third_position = strpos($html, 'THIRD');

    $this->assertNotFalse($first_position);
    $this->assertNotFalse($second_position);
    $this->assertNotFalse($third_position);

    $this->assertTrue($first_position < $second_position);
    $this->assertTrue($second_position < $third_position);
  }

  /**
   * Verifies that fieldsets render their child elements inside the expected
   * fieldset markup.
   */
  public function testRenderArrayRendersFieldset()
  {
    $render_array = [
      'details' => [
        'type' => 'fieldset',
        'label' => 'Details',
        'elements' => [
          [
            'name' => [
              'type' => 'textfield',
              'label' => 'Name',
              'value' => 'Richard',
            ],
          ],
        ],
      ],
    ];

    $html = fp_render_array($render_array);

    $this->assertStringContainsString("<fieldset class='fp-fieldset'", $html);
    $this->assertStringContainsString('<legend>Details</legend>', $html);
    $this->assertStringContainsString('Name', $html);
    $this->assertStringContainsString("value='Richard'", $html);
  }

  /**
   * Verifies that fp_render_content() supplies its outer wrapper by default.
   */
  public function testRenderContentIncludesWrapperByDefault()
  {
    $html = fp_render_content([
      '#id' => 'test_render_content',
      'message' => [
        'type' => 'markup_no_wrappers',
        'value' => 'Hello',
      ],
    ]);

    $this->assertStringContainsString("class='renderapi-content ", $html);
    $this->assertStringContainsString("id='render-test_render_content'", $html);
    $this->assertStringContainsString('Hello', $html);
    $this->assertStringContainsString('</div>', $html);
  }

  /**
   * Verifies that fp_render_content() can omit its outer wrapper when
   * explicitly requested.
   */
  public function testRenderContentCanOmitWrapper()
  {
    $html = fp_render_content([
      '#id' => 'test_render_content',
      'message' => [
        'type' => 'markup_no_wrappers',
        'value' => 'Hello',
      ],
    ], FALSE);

    $this->assertSame('Hello', $html);
  }

  /**
   * Verifies that the #id is passed through FlightPath's machine-readable
   * conversion before being used in the render wrapper ID.
   */
  public function testRenderContentUsesMachineReadableId()
  {
    $html = fp_render_content([
      '#id' => 'My Test Render',
      'message' => [
        'type' => 'markup_no_wrappers',
        'value' => 'Content',
      ],
    ]);

    $this->assertStringContainsString("id='render-My_Test_Render'", $html);
  }

  /**
   * Verifies that fp_get_form() adds default submit and validation handlers,
   * and that form properties (beginning with #) appear at the top.
   */
  public function testGetFormAddsDefaultHandlersAndOrdersElements()
  {
    $form = fp_get_form('render_test_form');

    $this->assertSame(['render_test_form_submit', ], $form['#submit_handlers']);

    $this->assertSame(['render_test_form_validate', ], $form['#validate_handlers']);

    $keys = array_keys($form);

    $this->assertSame('#submit_handlers', $keys[0]);
    $this->assertSame('#validate_handlers', $keys[1]);
    $this->assertSame('first', $keys[2]);
    $this->assertSame('second', $keys[3]);
    $this->assertSame('third', $keys[4]);
  }

  /**
   * Verifies that a form which already supplies handlers keeps those handlers
   * rather than having the defaults replace them.
   */
  public function testGetFormPreservesExistingHandlers()
  {
    $form = fp_get_form('render_test_form_with_handlers');

    $this->assertSame(['custom_submit', ], $form['#submit_handlers']);
    $this->assertSame(['custom_validate', ], $form['#validate_handlers'] );
  }

  /**
   * Verifies that required fields with blank submitted values generate a
   * form error.
   */
  public function testFormBasicValidateRejectsBlankRequiredValue()
  {
    $_SESSION['fp_form_errors'] = [];

    $form = [
      'name' => [
        'type' => 'textfield',
        'label' => 'Name',
        'required' => TRUE,
      ],
    ];

    form_basic_validate($form, [
      'values' => [
        'name' => '',
      ],
    ]);

    $this->assertTrue(form_has_errors());
    $this->assertSame('name', $_SESSION['fp_form_errors'][0]['name']);
  }

  /**
   * Verifies that a required field with a value does not generate an error.
   */
  public function testFormBasicValidateAcceptsRequiredValue()
  {
    unset($_SESSION['fp_form_errors']);

    $form = [
      'name' => [
        'type' => 'textfield',
        'label' => 'Name',
        'required' => TRUE,
      ],
    ];

    form_basic_validate($form, [
      'values' => [
        'name' => 'Richard',
      ],
    ]);

    $this->assertFalse(form_has_errors());
  }

  /**
   * Verifies that value elements protect server-defined values from being
   * changed in the submitted form state.
   */
  public function testFormBasicValidateRejectsChangedValueElement()
  {
    $_SESSION['fp_form_errors'] = [];

    $form = [
      'protected' => [
        'type' => 'value',
        'value' => 'expected',
      ],
    ];

    form_basic_validate($form, [
      'values' => [
        'protected' => 'tampered',
      ],
    ]);

    $this->assertTrue(form_has_errors());
    $this->assertSame('', $_SESSION['fp_form_errors'][0]['name']);
  }

  /**
   * Verifies that matching value elements pass validation.
   */
  public function testFormBasicValidateAcceptsMatchingValueElement()
  {
    unset($_SESSION['fp_form_errors']);

    $form = [
      'protected' => [
        'type' => 'value',
        'value' => 'expected',
      ],
    ];

    form_basic_validate($form, [
      'values' => [
        'protected' => 'expected',
      ],
    ]);

    $this->assertFalse(form_has_errors());
  }

  /**
   * form_basic_validate() compares trimmed values, so a padded value passes it.
   * form_restore_value_elements() then replaces every top-level value element
   * with the form definition's value, turned into a string the same way it is
   * written into the page, so handlers never see what the browser sent.
   */
  public function testRestoreValueElementsReplacesSubmittedValuesWithServerValues()
  {
    unset($_SESSION['fp_form_errors']);

    $form = [
      '#submit_handlers' => ['x'],
      'student_cwid' => ['type' => 'value', 'value' => '123'],
      'count' => ['type' => 'value', 'value' => 0],
      'flag_on' => ['type' => 'value', 'value' => TRUE],
      'flag_off' => ['type' => 'value', 'value' => FALSE],
      'nothing' => ['type' => 'value', 'value' => NULL],
      'missing' => ['type' => 'value'],
      'visible' => ['type' => 'textfield', 'value' => 'default'],
      'client' => ['type' => 'hidden', 'value' => 'rendered'],
    ];

    $form_state = [
      'values' => [
        'student_cwid' => ' 123 ',
        'count' => '0',
        'flag_on' => '1',
        'flag_off' => 'tampered',
        'nothing' => 'tampered',
        'missing' => 'tampered',
        'visible' => 'typed by the user',
        'client' => 'changed by the user',
      ],
    ];

    // The padded student id gets past the trimmed comparison...
    form_basic_validate($form, ['values' => ['student_cwid' => ' 123 ', 'count' => '0', 'flag_on' => '1', 'flag_off' => '', 'nothing' => '', 'missing' => '']]);
    $this->assertFalse(form_has_errors());

    // ...but the handlers get the server's values.
    form_restore_value_elements($form, $form_state);

    $this->assertSame('123', $form_state['values']['student_cwid']);
    $this->assertSame('0', $form_state['values']['count']);
    $this->assertSame('1', $form_state['values']['flag_on']);
    $this->assertSame('', $form_state['values']['flag_off']);
    $this->assertSame('', $form_state['values']['nothing']);
    $this->assertSame('', $form_state['values']['missing']);

    // Other element types keep what was submitted.
    $this->assertSame('typed by the user', $form_state['values']['visible']);
    $this->assertSame('changed by the user', $form_state['values']['client']);
    $this->assertArrayNotHasKey('#submit_handlers', $form_state['values']);
  }

  /**
   * Value elements inside a "fieldset" or a "cfieldset" (both keep them as
   * $element['elements'][$i][$name]) are restored too.  form_basic_validate()
   * does not check them at all, so without this they were fully controlled by
   * the browser.
   */
  public function testRestoreValueElementsIncludesElementsInsideFieldsets()
  {
    $form = [
      'plain_fs' => [
        'type' => 'fieldset',
        'label' => 'Plain',
        'elements' => [
          [
            'record_id' => ['type' => 'value', 'value' => 42],
            'note' => ['type' => 'textfield', 'value' => ''],
          ],
          [
            'second_group_id' => ['type' => 'value', 'value' => 'abc'],
          ],
        ],
      ],
      'collapsible_fs' => [
        'type' => 'cfieldset',
        'label' => 'Collapsible',
        'elements' => [
          [
            'owner_cwid' => ['type' => 'value', 'value' => 'CWID-1'],
            'secret' => ['type' => 'value', 'value' => NULL],
          ],
        ],
      ],
    ];

    $form_state = [
      'values' => [
        'record_id' => '999',
        'note' => 'typed by the user',
        'second_group_id' => 'tampered',
        'owner_cwid' => 'CWID-OTHER',
        'secret' => 'tampered',
      ],
    ];

    form_restore_value_elements($form, $form_state);

    $this->assertSame('42', $form_state['values']['record_id']);
    $this->assertSame('abc', $form_state['values']['second_group_id']);
    $this->assertSame('CWID-1', $form_state['values']['owner_cwid']);
    $this->assertSame('', $form_state['values']['secret']);
    $this->assertSame('typed by the user', $form_state['values']['note']);
    $this->assertArrayNotHasKey('plain_fs', $form_state['values']);
    $this->assertArrayNotHasKey('collapsible_fs', $form_state['values']);
  }

  /**
   * system_handle_form_submit() ends in a redirect, so it cannot be called
   * here.  Confirm it restores value elements right after the basic validation,
   * before any custom validator or submit handler runs.
   */
  public function testFormSubmitHandlerRestoresValueElementsBeforeHandlersRun()
  {
    $source = file_get_contents(__DIR__ . '/../../modules/system/system.module');
    $this->assertIsString($source);

    $validate = strpos($source, 'form_basic_validate($form, $form_state);');
    $restore = strpos($source, 'form_restore_value_elements($form, $form_state);');
    $handlers = strpos($source, 'foreach ($validate_handlers as $validate_callback)');

    $this->assertNotFalse($validate);
    $this->assertNotFalse($restore);
    $this->assertNotFalse($handlers);
    $this->assertGreaterThan($validate, $restore);
    $this->assertLessThan($handlers, $restore);
  }

  /**
   * Verifies that form_error() records the error in the session and marks
   * validation as failed.
   */
  public function testFormErrorRecordsSessionError()
  {
    unset($_SESSION['fp_form_errors']);

    form_error('name', 'Name is required.');

    $this->assertTrue(form_has_errors());
    $this->assertSame('name', $_SESSION['fp_form_errors'][0]['name']);
    $this->assertSame('Name is required.', $_SESSION['fp_form_errors'][0]['msg']);
  }

  /**
   * Verifies that form_error() can request that later validators stop running.
   */
  public function testFormErrorCanStopFurtherValidators()
  {
    unset($_SESSION['fp_form_errors']);
    unset($GLOBALS['form_error_stop_further_validators']);

    form_error('name', 'Fatal validation error.', TRUE);

    $this->assertTrue(form_has_errors());
    $this->assertTrue($GLOBALS['form_error_stop_further_validators']);
  }

  /**
   * Verifies the three basic states recognized by form_has_errors().
   */
  public function testFormHasErrorsRecognizesSessionStates()
  {
    unset($_SESSION['fp_form_errors']);
    $this->assertFalse(form_has_errors());

    $_SESSION['fp_form_errors'] = [];
    $this->assertFalse(form_has_errors());

    $_SESSION['fp_form_errors'] = [
      [
        'name' => 'field',
        'msg' => 'Invalid value.',
      ],
    ];

    $this->assertTrue(form_has_errors());
  }

  /**
   * Verifies that clear_session_form_values() removes saved submission
   * values for one callback without disturbing other callbacks.
   */
  public function testClearSessionFormValuesRemovesOnlySpecifiedCallback()
  {
    $_SESSION['fp_form_submissions'] = [
      'form_one' => [
        'values' => [
          'name' => 'Richard',
        ],
      ],
      'form_two' => [
        'values' => [
          'name' => 'Alex',
        ],
      ],
    ];

    clear_session_form_values('form_one');

    $this->assertArrayNotHasKey('form_one', $_SESSION['fp_form_submissions']);
    $this->assertArrayHasKey('form_two', $_SESSION['fp_form_submissions']);
    $this->assertSame('Alex', $_SESSION['fp_form_submissions']['form_two']['values']['name']);
  }

  /**
   * Verifies that fp_form_build_save() stores the build in the session under
   * a new random id each time, and fp_form_build_load() returns it.
   */
  public function testFormBuildSaveReturnsRandomIdAndLoadReturnsBuild()
  {
    $build = [
      'callback' => 'render_test_token_form',
      'form_type' => 'normal',
      'form_path' => 'render-test/form',
      'form_q' => 'render-test/form',
      'form_params' => ['one'],
      'form_include' => '',
      'default_redirect_path' => 'render-test/form',
      'default_redirect_query' => '',
    ];

    $id = fp_form_build_save($build);
    $second_id = fp_form_build_save($build);

    $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $id);
    $this->assertNotSame($id, $second_id);

    $loaded = fp_form_build_load($id);

    $this->assertIsArray($loaded);
    $this->assertSame('render_test_token_form', $loaded['callback']);
    $this->assertSame(['one'], $loaded['form_params']);
    $this->assertSame('render-test/form', $loaded['form_path']);
    $this->assertIsInt($loaded['created']);
  }

  /**
   * Verifies that unknown, empty, non-string and corrupted build ids are
   * rejected, which is what sends a forged submission to the expired-form path.
   */
  public function testFormBuildLoadRejectsUnknownOrMalformedIds()
  {
    $this->assertFalse(fp_form_build_load(''));
    $this->assertFalse(fp_form_build_load(NULL));
    $this->assertFalse(fp_form_build_load(['abc']));
    $this->assertFalse(fp_form_build_load(bin2hex(random_bytes(16))));

    $_SESSION['fp_form_builds']['not-an-array'] = 'system';

    $this->assertFalse(fp_form_build_load('not-an-array'));
  }

  /**
   * Verifies that only the newest 100 builds are kept, so the session cannot
   * grow without limit.
   */
  public function testFormBuildSaveKeepsOnlyNewestBuilds()
  {
    $oldest = fp_form_build_save(['callback' => 'oldest']);

    $ids = [];
    for ($i = 0; $i < 100; $i++) {
      $ids[] = fp_form_build_save(['callback' => 'form_' . $i]);
    }

    $this->assertCount(100, $_SESSION['fp_form_builds']);
    $this->assertFalse(fp_form_build_load($oldest));
    $this->assertSame('form_0', fp_form_build_load($ids[0])['callback']);
    $this->assertSame('form_99', fp_form_build_load($ids[99])['callback']);
  }

  /**
   * Verifies that fp_render_form() stores how to process the form in the
   * session, and the page carries only the random build id, the callback
   * name, a per-session token and the current student id.
   */
  public function testRenderFormStoresProcessingDetailsServerSide()
  {
    $original_item = $GLOBALS['fp_current_menu_router_item'] ?? NULL;

    try {
      $_GET = [
        'q' => 'render-test/form',
        'tab' => '2',
      ];
      $_REQUEST = $_GET;
      $GLOBALS['fp_current_menu_router_item'] = [
        'path' => 'render-test/form',
        'title' => '',
        'file' => 'modules/system/system.module',
      ];

      $html = fp_render_form('render_test_token_form', 'normal', 'param-one');

      $this->assertSame(1, preg_match("/name='form_build_id' value='([0-9a-f]{32})'/", $html, $matches));

      $build = fp_form_build_load($matches[1]);

      $this->assertIsArray($build);
      $this->assertSame('render_test_token_form', $build['callback']);
      $this->assertSame('normal', $build['form_type']);
      $this->assertSame('render-test/form', $build['form_path']);
      $this->assertSame('render-test/form', $build['form_q']);
      $this->assertSame(['param-one'], $build['form_params']);
      $this->assertSame('modules/system/system.module', $build['form_include']);
      $this->assertSame('render-test/form', $build['default_redirect_path']);
      $this->assertSame('tab=2', $build['default_redirect_query']);

      // None of the processing details are written into the page any more.
      foreach (['form_type', 'form_path', 'form_q_64', 'form_params', 'form_include', 'default_redirect_path', 'default_redirect_query'] as $name) {
        $this->assertStringNotContainsString("name='$name'", $html);
      }

      $this->assertStringContainsString("name='callback' value='render_test_token_form'", $html);
      $this->assertStringContainsString("name='form_token' value='" . fp_get_token('render_test_token_form') . "'", $html);
    }
    finally {
      if ($original_item === NULL) {
        unset($GLOBALS['fp_current_menu_router_item']);
      }
      else {
        $GLOBALS['fp_current_menu_router_item'] = $original_item;
      }
      unset($_GET);
      unset($_REQUEST);
    }
  }

  /**
   * Verifies that rendering the same form twice gives two different build
   * ids, so each rendered form is tracked separately.
   */
  public function testRenderFormUsesNewBuildIdEachTime()
  {
    $original_item = $GLOBALS['fp_current_menu_router_item'] ?? NULL;

    try {
      $_GET = [
        'q' => 'render-test/form',
      ];
      $_REQUEST = $_GET;
      $GLOBALS['fp_current_menu_router_item'] = [
        'path' => 'render-test/form',
        'title' => '',
      ];

      $first = fp_render_form('render_test_token_form');
      $second = fp_render_form('render_test_token_form');

      preg_match("/name='form_build_id' value='([0-9a-f]{32})'/", $first, $first_matches);
      preg_match("/name='form_build_id' value='([0-9a-f]{32})'/", $second, $second_matches);

      $this->assertNotEmpty($first_matches[1] ?? '');
      $this->assertNotEmpty($second_matches[1] ?? '');
      $this->assertNotSame($first_matches[1], $second_matches[1]);
    }
    finally {
      if ($original_item === NULL) {
        unset($GLOBALS['fp_current_menu_router_item']);
      }
      else {
        $GLOBALS['fp_current_menu_router_item'] = $original_item;
      }
      unset($_GET);
      unset($_REQUEST);
    }
  }

  /**
   * Verifies that a textarea's value cannot close the textarea and add HTML to the page.
   */
  public function testRenderElementEscapesTextareaValue()
  {
    foreach (['textarea', 'textarea_editor'] as $type) {
      $html = fp_render_element('comment', [
        'type' => $type,
        'value' => "It's 5 < 6</textarea><script>alert(1)</script>",
      ]);

      $this->assertStringContainsString('5 &lt; 6&lt;/textarea&gt;&lt;script&gt;alert(1)&lt;/script&gt;</textarea>', $html);
      $this->assertStringNotContainsString('<script>', $html);
      $this->assertSame(1, substr_count($html, '</textarea>'));
    }
  }

  /**
   * Verifies that entities which are already in a saved value still appear as the character the user
   * typed, unless the visual editor is on, which needs exactly what was saved.
   */
  public function testRenderElementTextareaEntities()
  {
    $had_tinymce = array_key_exists('tinymce_active', $GLOBALS);
    $original_tinymce = $GLOBALS['tinymce_active'] ?? NULL;

    try {
      unset($GLOBALS['tinymce_active']);
      $element = ['type' => 'textarea_editor', 'value' => '<p>Q&amp;A &lt;b&gt;</p>'];
      $html = fp_render_element('body', $element);
      $this->assertStringContainsString('&lt;p&gt;Q&amp;A &lt;b&gt;&lt;/p&gt;</textarea>', $html);

      $GLOBALS['tinymce_active'] = TRUE;
      $html = fp_render_element('body', $element);
      $this->assertStringContainsString('&lt;p&gt;Q&amp;amp;A &amp;lt;b&amp;gt;&lt;/p&gt;</textarea>', $html);

      // An ordinary textarea on the same page is not affected.
      $html = fp_render_element('notes', ['type' => 'textarea', 'value' => 'Q&amp;A']);
      $this->assertStringContainsString('>Q&amp;A</textarea>', $html);
    }
    finally {
      if ($had_tinymce) {
        $GLOBALS['tinymce_active'] = $original_tinymce;
      }
      else {
        unset($GLOBALS['tinymce_active']);
      }
    }
  }

  /**
   * Verifies that an empty textarea stays empty.
   */
  public function testRenderElementTextareaWithoutValue()
  {
    $html = fp_render_element('comment', ['type' => 'textarea', 'value' => NULL]);
    $this->assertStringContainsString('></textarea>', $html);
  }
}


/**
 * Test form callback used by fp_get_form().
 */
function render_test_form(): array
{
  return [
    'third' => [
      'type' => 'textfield',
      'weight' => 20,
    ],
    'first' => [
      'type' => 'textfield',
      'weight' => -10,
    ],
    'second' => [
      'type' => 'textfield',
      'weight' => 5,
    ],
  ];
}


/**
 * Test form callback that supplies its own submit and validation handlers.
 */
function render_test_form_with_handlers(): array
{
  return [
    '#submit_handlers' => ['custom_submit'],
    '#validate_handlers' => ['custom_validate'],
    'field' => [
      'type' => 'textfield',
    ],
  ];
}

/**
 * Test form callback used to exercise fp_render_form() and its stored build.
 */
function render_test_token_form($param = ''): array
{
  return [
    'message' => [
      'type' => 'markup',
      'value' => '<p>Token test form</p>',
    ],
  ];
}
