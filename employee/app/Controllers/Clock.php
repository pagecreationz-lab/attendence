<?php

namespace App\Controllers;

use DateTimeImmutable;
use DateTimeZone;

class Clock extends BaseController
{
    private const TIMEZONE = 'Asia/Kolkata';
    private const LATE_AFTER = '09:15';

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone(self::TIMEZONE));
    }

    private function employee(): ?array
    {
        $id = session()->get('employee_id');
        if (!$id) {
            return null;
        }

        $employee = db_connect()->table('employees e')->select('e.*, s.name AS shift_name, s.starts_at AS shift_starts_at, s.ends_at AS shift_ends_at')
            ->join('shifts s', 's.id = e.shift_id', 'left')->where('e.id', $id)->get()->getRowArray();
        if (!$employee || !hash_equals(hash('sha256', $employee['password']), (string) session()->get('credential'))) {
            session()->remove(['employee_id', 'credential']);
            return null;
        }

        return $employee;
    }

    public function index()
    {
        helper('form');
        $employee = $this->employee();
        $now = $this->now();
        $history = [];
        if ($employee) {
            $history = db_connect()->table('attendance')->where('employee_id', $employee['id'])
                ->orderBy('work_date', 'DESC')->get(14)->getResultArray();
        }

        return view('clock', ['employee' => $employee, 'now' => $now, 'history' => $history]);
    }

    public function login()
    {
        $key = 'login-'.hash('sha256', $this->request->getIPAddress());
        if (!service('throttler')->check($key, 8, 60)) {
            return redirect()->to('/')->with('notice', 'Too many attempts. Try again in a minute.');
        }

        $code = $this->request->getPost('code');
        $password = $this->request->getPost('password');
        if (!is_string($code) || strlen($code) > 24 || !is_string($password) || strlen($password) > 72 || str_contains($password, "\0")) {
            return redirect()->to('/')->with('notice', 'Check your employee code and password.');
        }

        $employee = db_connect()->table('employees')->where('code', strtoupper(trim($code)))->get()->getRowArray();
        $valid = password_verify($password, $employee['password'] ?? '$2y$12$QrujC7WVBDWFonhQVR4bJeZiV6Sn5n9fY0Gfgi.DhuUsTeB4pYkci');
        if (!$employee || !$valid) {
            return redirect()->to('/')->with('notice', 'Check your employee code and password.');
        }

        session()->regenerate(true);
        session()->set(['employee_id' => $employee['id'], 'credential' => hash('sha256', $employee['password'])]);
        return redirect()->to('/');
    }

    public function logout()
    {
        session()->destroy();
        return redirect()->to('/');
    }

    public function punch(string $action)
    {
        $employee = $this->employee();
        if (!$employee || !in_array($action, ['in', 'out'], true)) {
            return redirect()->to('/');
        }

        $db = db_connect();
        $db->transException(true)->transBegin();
        try {
            $locked = $db->query('SELECT id, joined_on, password FROM employees WHERE id = ? FOR UPDATE', [$employee['id']])->getRowArray();
            if (!$locked || !hash_equals($locked['password'], $employee['password'])) {
                $db->transRollback();
                return redirect()->to('/');
            }

            $now = $this->now();
            $date = $now->format('Y-m-d');
            $time = $now->format('H:i:s');
            $key = ['employee_id' => $employee['id'], 'work_date' => $date];
            $attendance = $db->table('attendance')->where($key)->get()->getRowArray();

            if ($date < $locked['joined_on']) {
                $message = 'Your employment start date has not arrived.';
            } elseif ($attendance && $attendance['status'] === 'On leave') {
                $message = 'An administrator has marked your attendance for today.';
            } elseif ($action === 'in' && !$attendance) {
                $db->table('attendance')->insert($key + [
                    'status' => $now->format('H:i') > self::LATE_AFTER ? 'Late' : 'Present',
                    'checked_in' => $time,
                ]);
                $message = 'Check-in saved.';
            } elseif ($action === 'out' && !empty($attendance['checked_in']) && empty($attendance['checked_out'])) {
                if ($time < $attendance['checked_in']) {
                    $message = 'Check-out must be after your recorded check-in. Contact your administrator.';
                } else {
                    $db->table('attendance')->where($key)->update(['checked_out' => $time]);
                    $message = 'Check-out saved.';
                }
            } else {
                $message = $action === 'in' ? 'You already checked in today.' : 'Check in first, or review your recorded check-out.';
            }

            if (!$db->transStatus() || !$db->transCommit()) {
                throw new \RuntimeException('Could not commit attendance.');
            }
        } catch (\Throwable $exception) {
            $db->transRollback();
            log_message('error', 'Attendance write failed: {message}', ['message' => $exception->getMessage()]);
            $message = 'Attendance could not be saved. Please try again.';
        }

        return redirect()->to('/')->with('notice', $message);
    }
}

