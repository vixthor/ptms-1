/**
 * Creates the three PTMS data-collection Google Forms, each with its own
 * response spreadsheet, in the Google account that runs it.
 *
 * How to use
 *   1. Open https://script.google.com, click "New project".
 *   2. Replace the code with this file, then click Run (function: createPtmsForms).
 *   3. Approve the permissions prompt. The execution log lists each form's
 *      share link, edit link and response sheet.
 *
 * Importing the responses
 *   In each response sheet: File > Download > Comma-separated values (.csv),
 *   save as teachers.csv / students.csv / subjects.csv in storage/app/imports/
 *   on the server, then run:
 *     php artisan db:seed --class=SchoolDataImportSeeder --force
 *
 * The question titles below are what the seeders read (TeacherImportSeeder,
 * StudentImportSeeder, SubjectImportSeeder). Don't rename them in the form.
 */
function createPtmsForms() {
  const school = 'Prime Torch Bearers Montessori School';

  const teachers = newForm_(
    'PTMS – Teacher Information',
    'Please fill this in so we can set up your ' + school + ' portal account. ' +
      'Your login details will be emailed to the address you enter.'
  );
  text_(teachers, 'First name', true);
  text_(teachers, 'Last name', true);
  email_(teachers, 'Email address', 'Your login details will be sent here.');
  text_(teachers, 'Phone number', true);
  choice_(teachers, 'Gender', ['Female', 'Male']);
  text_(teachers, 'Nationality', true, 'e.g. Nigerian');
  text_(teachers, 'Home address', true);
  text_(teachers, 'City', true);
  text_(teachers, 'Class you teach', false,
    'Write the class name exactly as the school uses it, e.g. Primary 1. Leave blank if you are not a class teacher.');

  const students = newForm_(
    'PTMS – Student & Parent Information',
    'One response per child. Parents and guardians sign in to the ' + school +
      ' portal with their child\'s login, which will be emailed to the login email below.'
  );
  text_(students, 'Student first name', true);
  text_(students, 'Student last name', true);
  choice_(students, 'Gender', ['Female', 'Male']);
  students.addDateItem().setTitle('Date of birth').setRequired(true);
  text_(students, 'Class', true, 'e.g. Primary 1');
  text_(students, 'Admission number', false, 'Leave blank if you don\'t know it.');
  text_(students, 'Nationality', true, 'e.g. Nigerian');
  text_(students, 'Religion', false);
  text_(students, 'Blood group', false, 'e.g. O+');
  email_(students, 'Login email',
    'A parent\'s email is fine. Each child needs a different email address, because each child has their own login.');
  text_(students, 'Parent phone number', true);
  text_(students, "Father's name", false);
  text_(students, "Father's phone", false);
  text_(students, "Mother's name", false);
  text_(students, "Mother's phone", false);
  text_(students, 'Home address', true);
  text_(students, 'City', true);

  const subjects = newForm_(
    'PTMS – Subjects',
    'One response per subject. Tick every term it is taught in and list every class that takes it.'
  );
  text_(subjects, 'Subject name', true, 'e.g. Mathematics');
  text_(subjects, 'Class(es)', true, 'Separate several classes with commas, e.g. Primary 1, Primary 2');
  subjects.addCheckboxItem()
    .setTitle('Term(s)')
    .setHelpText('Term names must match the terms created in the portal\'s Academic Settings.')
    .setChoiceValues(['First Term', 'Second Term', 'Third Term'])
    .setRequired(true);
  choice_(subjects, 'Subject type', ['Core', 'General', 'Elective', 'Optional']);

  [teachers, students, subjects].forEach(function (form) {
    const sheet = SpreadsheetApp.create(form.getTitle() + ' (Responses)');
    form.setDestination(FormApp.DestinationType.SPREADSHEET, sheet.getId());
    Logger.log('%s\n  Share: %s\n  Edit: %s\n  Responses: %s',
      form.getTitle(), form.getPublishedUrl(), form.getEditUrl(), sheet.getUrl());
  });
}

function newForm_(title, description) {
  return FormApp.create(title)
    .setDescription(description)
    .setCollectEmail(false)
    .setAllowResponseEdits(true)
    .setLimitOneResponsePerUser(false);
}

function text_(form, title, required, helpText) {
  const item = form.addTextItem().setTitle(title).setRequired(required);
  if (helpText) {
    item.setHelpText(helpText);
  }
  return item;
}

function email_(form, title, helpText) {
  return text_(form, title, true, helpText)
    .setValidation(FormApp.createTextValidation().requireTextIsEmail().build());
}

function choice_(form, title, choices) {
  return form.addMultipleChoiceItem().setTitle(title).setChoiceValues(choices).setRequired(true);
}
