<?php

namespace App\Interfaces;

interface UserInterface
{
    public function createTeacher($request);

    public function updateTeacher($request);

    public function createStudent($request);

    public function updateStudent($request);

    public function getAllStudents($current_session, $class_id, $section_id, $per_page = null);

    public function getAllStudentsBySession($session_id);

    public function getAllStudentsBySessionCount($session_id);

    public function findStudent($id);

    public function findTeacher($id);

    public function getAllTeachers($per_page = null);

    public function changePassword($new_password);
}
