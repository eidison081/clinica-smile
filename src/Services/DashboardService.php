<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

final class DashboardService
{
    /**
     * Indicadores do período. "Hoje"/"agora" são sempre no fuso da
     * clínica (config/app.php: America/Sao_Paulo), nunca no fuso do
     * servidor — mesmo quando chamado fora do boot web.
     *
     * Contagens: appointments_today = consultas de hoje exceto canceladas;
     * confirmed/pending_appointments/cancelled/completed/no_show são do
     * período; pending_requests_count é a fila atual do site (sem recorte
     * de período) e pending_count soma pendentes do período + essa fila.
     */
    public static function overview(string $startDate, string $endDate): array
    {
        $pdo = Database::pdo();
        $now = ScheduleService::now();
        $today = $now->format('Y-m-d');
        $nowTime = $now->format('H:i');

        // Contracted revenue in period (excluding cancelled)
        $stmt = $pdo->prepare(
            "SELECT COALESCE(SUM(contracted_amount), 0) FROM revenue_contracts WHERE status != 'cancelled' AND contract_date BETWEEN ? AND ?"
        );
        $stmt->execute([$startDate, $endDate]);
        $contractedPeriod = round((float) $stmt->fetchColumn(), 2);

        // Cash actually received in period
        $stmt = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM payments WHERE payment_date BETWEEN ? AND ?');
        $stmt->execute([$startDate, $endDate]);
        $receivedPeriod = round((float) $stmt->fetchColumn(), 2);

        // Paid expenses in period
        $stmt = $pdo->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE status = 'paid' AND COALESCE(paid_at, expense_date) BETWEEN ? AND ?"
        );
        $stmt->execute([$startDate, $endDate]);
        $expensesPaidPeriod = round((float) $stmt->fetchColumn(), 2);

        // Pending expenses (accounts payable total)
        $accountsPayable = round((float) $pdo->query("SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE status = 'pending'")->fetchColumn(), 2);

        // Total accounts receivable across active contracts
        $recRow = $pdo->query(
            "SELECT
                COALESCE(SUM(CASE WHEN status != 'cancelled' THEN contracted_amount ELSE 0 END), 0) AS contracted,
                COALESCE((SELECT SUM(p.amount) FROM payments p INNER JOIN revenue_contracts rc ON rc.id = p.contract_id WHERE rc.status != 'cancelled'), 0) AS paid
             FROM revenue_contracts"
        )->fetch();
        $accountsReceivable = max(0.0, round((float) $recRow['contracted'] - (float) $recRow['paid'], 2));

        // Appointments today
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE appointment_date = ? AND status != 'cancelled'");
        $stmt->execute([$today]);
        $appointmentsToday = (int) $stmt->fetchColumn();

        // Status counts in period
        $stmt = $pdo->prepare(
            'SELECT status, COUNT(*) AS qty FROM appointments WHERE appointment_date BETWEEN ? AND ? GROUP BY status'
        );
        $stmt->execute([$startDate, $endDate]);
        $statusMap = ['pending' => 0, 'confirmed' => 0, 'completed' => 0, 'cancelled' => 0, 'no_show' => 0];
        foreach ($stmt->fetchAll() as $row) {
            $statusMap[$row['status']] = (int) $row['qty'];
        }

        // Pending website requests
        $pendingRequests = (int) $pdo->query("SELECT COUNT(*) FROM appointment_requests WHERE status = 'pending'")->fetchColumn();

        // New patients in period
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM patients WHERE substr(created_at, 1, 10) BETWEEN ? AND ?');
        $stmt->execute([$startDate, $endDate]);
        $newPatients = (int) $stmt->fetchColumn();

        // Attendance rate: completed / (completed + no_show).
        // Sem concluídos nem ausências no período não há taxa: null
        // (a tela mostra "Sem dados"), nunca um 100% inventado.
        $completedTotal = $statusMap['completed'];
        $noShowTotal = $statusMap['no_show'];
        $attendanceDenom = $completedTotal + $noShowTotal;
        $attendanceRate = $attendanceDenom > 0 ? round(($completedTotal / $attendanceDenom) * 100, 1) : null;

        // 6-month financial evolution (actual received vs paid expenses)
        $months = [];
        $baseMonth = $now->modify('first day of this month')->setTime(0, 0);
        for ($i = 5; $i >= 0; $i--) {
            $mStart = $baseMonth->modify("-{$i} months");
            $mEnd = $mStart->modify('last day of this month');
            $sStr = $mStart->format('Y-m-d');
            $eStr = $mEnd->format('Y-m-d');

            $inS = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM payments WHERE payment_date BETWEEN ? AND ?');
            $inS->execute([$sStr, $eStr]);
            $inVal = round((float) $inS->fetchColumn(), 2);

            $outS = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE status = 'paid' AND COALESCE(paid_at, expense_date) BETWEEN ? AND ?");
            $outS->execute([$sStr, $eStr]);
            $outVal = round((float) $outS->fetchColumn(), 2);

            $months[] = [
                'label' => self::ptMonthLabel($mStart),
                'received' => $inVal,
                'expenses' => $outVal,
            ];
        }

        // Top procedures in period (or all non-cancelled)
        $stmt = $pdo->prepare(
            "SELECT pr.name, COUNT(a.id) AS total_count, COALESCE(SUM(pr.price), 0) AS reference_value
             FROM appointments a
             INNER JOIN procedures pr ON pr.id = a.procedure_id
             WHERE a.status != 'cancelled' AND a.appointment_date BETWEEN ? AND ?
             GROUP BY pr.id, pr.name
             ORDER BY total_count DESC, reference_value DESC
             LIMIT 5"
        );
        $stmt->execute([$startDate, $endDate]);
        $topProcedures = $stmt->fetchAll();

        // Upcoming appointments: pending/confirmed de hoje em diante,
        // sem horários já passados de hoje (início estritamente depois
        // do minuto atual no fuso da clínica).
        $stmt = $pdo->prepare(
            "SELECT a.*, p.name AS patient_name, prof.name AS professional_name, prof.accent_color AS professional_color, pr.name AS procedure_name
             FROM appointments a
             INNER JOIN patients p ON p.id = a.patient_id
             INNER JOIN professionals prof ON prof.id = a.professional_id
             INNER JOIN procedures pr ON pr.id = a.procedure_id
             WHERE a.status IN ('confirmed', 'pending')
               AND (a.appointment_date > ?
                    OR (a.appointment_date = ? AND substr(a.start_time, 1, 5) > ?))
             ORDER BY a.appointment_date ASC, a.start_time ASC
             LIMIT 6"
        );
        $stmt->execute([$today, $today, $nowTime]);
        $upcoming = $stmt->fetchAll();

        return [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'contracted_period' => $contractedPeriod,
            'received_period' => $receivedPeriod,
            'expenses_paid_period' => $expensesPaidPeriod,
            'operating_result' => round($receivedPeriod - $expensesPaidPeriod, 2),
            'accounts_payable' => $accountsPayable,
            'accounts_receivable' => $accountsReceivable,
            'appointments_today' => $appointmentsToday,
            'confirmed_count' => $statusMap['confirmed'],
            'pending_count' => $statusMap['pending'] + $pendingRequests,
            'pending_appointments_count' => $statusMap['pending'],
            'pending_requests_count' => $pendingRequests,
            'cancelled_count' => $statusMap['cancelled'],
            'completed_count' => $statusMap['completed'],
            'no_show_count' => $statusMap['no_show'],
            'new_patients' => $newPatients,
            'attendance_rate' => $attendanceRate,
            'monthly_evolution' => $months,
            'top_procedures' => $topProcedures,
            'upcoming_appointments' => $upcoming,
        ];
    }

    private static function ptMonthLabel(\DateTimeImmutable $dt): string
    {
        $map = [
            1 => 'Jan', 2 => 'Fev', 3 => 'Mar', 4 => 'Abr',
            5 => 'Mai', 6 => 'Jun', 7 => 'Jul', 8 => 'Ago',
            9 => 'Set', 10 => 'Out', 11 => 'Nov', 12 => 'Dez',
        ];
        return ($map[(int) $dt->format('n')] ?? $dt->format('M')) . '/' . $dt->format('y');
    }
}
