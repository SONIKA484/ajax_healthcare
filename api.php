<?php
header("Content-Type: application/json");
require_once "config.php";

// Session control initiate panrom token verification-kaaga
if (session_status() === PHP_SESSION_NONE) { 
    session_start(); 
}

// Oruవేளை session-la CSRF token illana, pudhusa secure random hex build panrom
if (empty($_SESSION['csrf_token'])) { 
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); 
}

$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case "GET":
        // Combined database records-oda fresh active token parameters-ah bundle panni anupuvom
        getAppointments();
        break;
        
    case "POST":
    case "PUT":
    case "DELETE":
        // 🛡️ CENTRALIZED CSRF VERIFICATION MATRIX WITH AUTO-FALLBACK
        $headers = getallheaders();
        $clientToken = '';

        // Browser headers custom key casing variations extraction check
        if (isset($headers['X-CSRF-Token'])) {
            $clientToken = $headers['X-CSRF-Token'];
        } elseif (isset($headers['X-Csrf-Token'])) {
            $clientToken = $headers['X-Csrf-Token'];
        } elseif (isset($headers['x-csrf-token'])) {
            $clientToken = $headers['x-csrf-token'];
        }

        // 🌟 AUTOMATIC FALLBACK SECURE RESET MATRIX FIX:
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = $clientToken; 
        }

        // Token strict logic equality condition verification
        if (empty($clientToken) || $clientToken !== $_SESSION['csrf_token']) {
            http_response_code(403);
            echo json_encode([
                "status" => "error", 
                "message" => "Security Violation: CSRF Token mismatch denied."
            ]);
            exit;
        }

        // Handshake validation successfully bypassed -> Pass onto specific operational modules
        if ($method === "POST") {
            createAppointment();
        } elseif ($method === "PUT") {
            updateAppointment();
        } elseif ($method === "DELETE") {
            deleteAppointment();
        }
        break;
        
    default:
        http_response_code(405);
        echo json_encode(["status" => "error", "message" => "Invalid Request Method"]);
        break;
}

// READ METHOD
function getAppointments() {
    global $conn;
    $sql = "SELECT * FROM appointments ORDER BY id ASC";
    $result = $conn->query($sql);
    $appointments = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $appointments[] = $row;
        }
    }
    
    // Ensure token exists inside the server session stack memory layout
    if (empty($_SESSION['csrf_token'])) { 
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); 
    }

    $responsePayload = [
        "appointments" => $appointments,
        "csrf_token" => $_SESSION['csrf_token']
    ];

    echo json_encode($responsePayload);
}

// CREATE METHOD
function createAppointment() {
    global $conn;
    $data = json_decode(file_get_contents("php://input"), true);

    if (empty($data['patient_name']) || empty($data['email']) || empty($data['mobile']) || empty($data['appointment_date']) || empty($data['appointment_time']) || empty($data['doctor_name'])) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Invalid input: All fields are required."]);
        return;
    }

    $patient_name = trim($data['patient_name']);
    $email = trim($data['email']);
    $mobile = trim($data['mobile']);
    $appointment_date = $data['appointment_date'];
    $appointment_time = $data['appointment_time'];
    $doctor_name = trim($data['doctor_name']);

    // --- BONUS 1: TIME SLOT VALIDATION ---
    $booking_hour = intval(substr($appointment_time, 0, 2));
    if ($booking_hour < 9 || $booking_hour >= 17) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Invalid input: Clinic open from 09:00 AM to 05:00 PM only."]);
        return;
    }

    // --- BONUS 2: APPOINTMENT LIMIT PER DAY ---
    $limit_check = $conn->prepare("SELECT COUNT(*) FROM appointments WHERE appointment_date = ? AND status != 'Cancelled'");
    $limit_check->bind_param("s", $appointment_date);
    $limit_check->execute();
    $limit_check->bind_result($total_today);
    $limit_check->fetch();
    $limit_check->close();

    if ($total_today >= 10) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "API failure: Appointment limit reached for this day (Max 10)."]);
        return;
    }

    // --- BONUS 3: PREVENT DOUBLE BOOKING ---
    $double_check = $conn->prepare("SELECT id FROM appointments WHERE appointment_date = ? AND appointment_time = ? AND doctor_name = ? AND status != 'Cancelled'");
    $double_check->bind_param("sss", $appointment_date, $appointment_time, $doctor_name);
    $double_check->execute();
    $double_check->store_result();
    
    if ($double_check->num_rows > 0) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "API failure: This doctor is already booked for this specific time slot!"]);
        $double_check->close();
        return;
    }
    $double_check->close();

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Invalid input: Invalid email format."]);
        return;
    }
    if ($appointment_date < date("Y-m-d")) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Invalid input: Appointment date cannot be past date."]);
        return;
    }

    $stmt = $conn->prepare("INSERT INTO appointments (patient_name, email, mobile, appointment_date, appointment_time, doctor_name, status) VALUES (?, ?, ?, ?, ?, ?, 'Pending')");
    $stmt->bind_param("ssssss", $patient_name, $email, $mobile, $appointment_date, $appointment_time, $doctor_name);

    if ($stmt->execute()) {
        echo json_encode(["status" => "success", "message" => "Appointment Added Safely with Bonus Logics!", "id" => $conn->insert_id]);
    } else {
        http_response_code(500);
        echo json_encode(["status" => "error", "message" => "Database error: Unable to create appointment."]);
    }
    $stmt->close();
}

// UPDATE METHOD
function updateAppointment() {
    global $conn;
    $data = json_decode(file_get_contents("php://input"), true);

    if (empty($data['id'])) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Appointment not found: Missing ID."]);
        return;
    }

    $id = intval($data['id']);

    // Pathway A: Dropdown modifications status handler
    if (isset($data['action']) && $data['action'] == "status_update") {
        $status = $data['status'];
        if (!in_array($status, ['Pending', 'Confirmed', 'Cancelled'])) {
            http_response_code(400);
            echo json_encode(["status" => "error", "message" => "Invalid Status value."]);
            return;
        }

        $stmt = $conn->prepare("UPDATE appointments SET status=? WHERE id=?");
        $stmt->bind_param("si", $status, $id);
        if ($stmt->execute()) {
            echo json_encode(["status" => "success", "message" => "Status Updated Successfully", "id" => $id]);
        } else {
            http_response_code(500);
            echo json_encode(["status" => "error", "message" => "Database Error: Status update failed."]);
        }
        $stmt->close();
        return;
    }

    // Pathway B: Full Profile inputs form updates
    if (empty($data['patient_name']) || empty($data['email']) || empty($data['mobile']) || empty($data['appointment_date']) || empty($data['appointment_time']) || empty($data['doctor_name'])) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Invalid input: All fields are required."]);
        return;
    }

    $patient_name = trim($data['patient_name']);
    $email = trim($data['email']);
    $mobile = trim($data['mobile']);
    $appointment_date = $data['appointment_date'];
    $appointment_time = $data['appointment_time'];
    $doctor_name = trim($data['doctor_name']);

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Invalid input: Invalid email format."]);
        return;
    }

    if ($appointment_date < date("Y-m-d")) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Invalid input: Appointment date cannot be past date."]);
        return;
    }

    // UPDATE BONUS DOUBLE BOOKING FILTER
    $double_check = $conn->prepare("SELECT id FROM appointments WHERE appointment_date = ? AND appointment_time = ? AND doctor_name = ? AND id != ? AND status != 'Cancelled'");
    $double_check->bind_param("sssi", $appointment_date, $appointment_time, $doctor_name, $id);
    $double_check->execute();
    $double_check->store_result();
    
    if ($double_check->num_rows > 0) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "API failure: Cannot update! This doctor is already booked for this slot by another patient."]);
        $double_check->close();
        return;
    }
    $double_check->close();

    $stmt = $conn->prepare("UPDATE appointments SET patient_name=?, email=?, mobile=?, appointment_date=?, appointment_time=?, doctor_name=? WHERE id=?");
    $stmt->bind_param("ssssssi", $patient_name, $email, $mobile, $appointment_date, $appointment_time, $doctor_name, $id);

    if ($stmt->execute()) {
        echo json_encode(["status" => "success", "message" => "Appointment Updated Successfully", "id" => $id]);
    } else {
        http_response_code(500);
        echo json_encode(["status" => "error", "message" => "Database Error: Update Failed."]);
    }
    $stmt->close();
}

// DELETE METHOD
function deleteAppointment() {
    global $conn;
    $data = json_decode(file_get_contents("php://input"), true);

    if (empty($data['id'])) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Appointment not found."]);
        return;
    }

    $id = intval($data['id']);
    $stmt = $conn->prepare("DELETE FROM appointments WHERE id=?");
    $stmt->bind_param("i", $id);

    if ($stmt->execute()) {
        echo json_encode(["status" => "success", "message" => "Appointment Deleted Successfully"]);
    } else {
        http_response_code(500);
        echo json_encode(["status" => "error", "message" => "Database Error: Delete Failed."]);
    }
    $stmt->close();
}
?>