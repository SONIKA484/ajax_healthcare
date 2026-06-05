const form = document.getElementById("appointmentForm");
form.addEventListener("submit", saveAppointment);

window.onload = () => {
    loadAppointments();
};

// Global function helper to display message states cleanly
function displayMessage(text, isError = false) {
    const messageDiv = document.getElementById("message");
    const className = isError ? "error-message" : "success-message";
    messageDiv.innerHTML = `<div class="${className}">${text}</div>`;
    setTimeout(() => { messageDiv.innerHTML = ""; }, 4000);
}

// READ METHOD: Fetch data bundle + Map dynamic token to hidden HTML input field
async function loadAppointments(highlightId = null) {
    try {
        const response = await fetch("api.php");
        const dataResult = await response.json();
        
        // Split data package bundle safely out
        window.appointments = dataResult.appointments;
        const appointments = window.appointments;

        // 🛡️ TARGET LINE INTEGRATION:
        // Automatically injects the fresh server-generated token directly inside our hidden form input field
        if (dataResult.csrf_token) {
            document.getElementById("csrf_token_field").value = dataResult.csrf_token;
        }

        // Counters update dashboard UI cards instantly
        document.getElementById("totalAppointments").textContent = appointments.length;
        document.getElementById("pendingCount").textContent = appointments.filter(a => a.status === "Pending").length;
        document.getElementById("confirmedCount").textContent = appointments.filter(a => a.status === "Confirmed").length;
        document.getElementById("cancelledCount").textContent = appointments.filter(a => a.status === "Cancelled").length;

        let rows = "";
        appointments.forEach(appointment => {
            const isHighlighted = highlightId && appointment.id == highlightId ? 'style="background-color: #fef08a; transition: 1s;"' : '';
            
            // 🌟 FIXED CLEAN DATA RENDERING ROW WITHOUT EXTRANEOUS COMMENT TEXTS
            rows += `
            <tr id="row-${appointment.id}" ${isHighlighted}>
                <td>${appointment.id}</td>
                <td>${appointment.patient_name}</td>
                <td>${appointment.email}</td>
                <td>${appointment.mobile}</td>
                <td>${appointment.doctor_name}</td>
                <td>${appointment.appointment_date}</td>
                <td>${appointment.appointment_time}</td>
                <td>
                    <select onchange="updateStatus(${appointment.id}, this.value)">
                        <option value="Pending" ${appointment.status == "Pending" ? "selected" : ""}>Pending</option>
                        <option value="Confirmed" ${appointment.status == "Confirmed" ? "selected" : ""}>Confirmed</option>
                        <option value="Cancelled" ${appointment.status == "Cancelled" ? "selected" : ""}>Cancelled</option>
                    </select>
                </td>
                <td>
                    <button class="edit-btn" onclick="editAppointment(${appointment.id})"><i class="fas fa-edit"></i></button>
                    <button class="delete-btn" onclick="deleteAppointment(${appointment.id})"><i class="fas fa-trash"></i></button>
                </td>
            </tr>`;
        });

        document.getElementById("appointmentTable").innerHTML = rows;

        // Clear highlight effect smoothly after a short delay
        if (highlightId) {
            setTimeout(() => {
                const el = document.getElementById(`row-${highlightId}`);
                if (el) el.style.backgroundColor = "";
            }, 2500);
        }
    } catch (err) {
        displayMessage("API failure messages: Could not sync with database.", true);
    }
}

// CREATE & UPDATE METHOD: Form submit process reading from hidden element field
async function saveAppointment(e) {
    e.preventDefault();

    // Pull the token directly from our hidden DOM element source anchor block
    const tokenField = document.getElementById("csrf_token_field");
    const currentCsrfToken = tokenField ? tokenField.value : "";

    const id = document.getElementById("id").value;
    const dateInput = document.getElementById("appointment_date").value;
    const mobileInput = document.getElementById("mobile").value;

    // Frontend Validations (Step 12 Checklist requirements matching)
    const today = new Date().toISOString().split('T')[0];
    if (dateInput < today) {
        displayMessage("Invalid input: Appointment date cannot be past date.", true);
        return;
    }

    if (mobileInput.length < 10 || mobileInput.length > 15 || isNaN(mobileInput)) {
        displayMessage("Invalid input: Mobile number must be between 10-15 digits.", true);
        return;
    }

    const data = {
        id: id,
        patient_name: document.getElementById("patient_name").value,
        email: document.getElementById("email").value,
        mobile: mobileInput,
        appointment_date: dateInput,
        appointment_time: document.getElementById("appointment_time").value,
        doctor_name: document.getElementById("doctor_name").value
    };

    let method = id ? "PUT" : "POST";

    try {
        const response = await fetch("api.php", {
            method: method,
            headers: { 
                "Content-Type": "application/json",
                // 🛡️ HIDDEN INPUT SHIFT TUNNEL: Pass token inside headers payload structure
                "X-CSRF-Token": currentCsrfToken
            },
            body: JSON.stringify(data)
        });

        const result = await response.json();

        if (response.ok) {
            displayMessage(result.message, false);
            form.reset();
            document.getElementById("id").value = "";
            loadAppointments(result.id || id);
        } else {
            displayMessage(result.message || "Invalid input", true);
        }
    } catch (error) {
        displayMessage("API failure messages: Failed to save data.", true);
    }
}

// EDIT CONTROLLER: Populates details back to input fields from global memory cache
function editAppointment(id) {
    const appointment = window.appointments.find(a => a.id == id);
    if (!appointment) {
        displayMessage("Appointment not found", true);
        return;
    }

    document.getElementById("id").value = appointment.id;
    document.getElementById("patient_name").value = appointment.patient_name;
    document.getElementById("email").value = appointment.email;
    document.getElementById("mobile").value = appointment.mobile;
    document.getElementById("appointment_date").value = appointment.appointment_date;
    document.getElementById("appointment_time").value = appointment.appointment_time;
    document.getElementById("doctor_name").value = appointment.doctor_name;

    displayMessage(`Editing Appointment ID : ${id}`, false);
}

// DELETE CONTROLLER: Clear record with header validation pass tracking
async function deleteAppointment(id) {
    if (!confirm("Are you sure you want to delete this appointment?")) return;

    const tokenField = document.getElementById("csrf_token_field");
    const currentCsrfToken = tokenField ? tokenField.value : "";

    try {
        const response = await fetch("api.php", {
            method: "DELETE",
            headers: { 
                "Content-Type": "application/json",
                // 🛡️ HIDDEN INPUT SHIFT TUNNEL: Pass token inside headers payload structure
                "X-CSRF-Token": currentCsrfToken
            },
            body: JSON.stringify({ id: id })
        });

        const result = await response.json();
        if (response.ok) {
            displayMessage(result.message, false);
            loadAppointments();
        } else {
            displayMessage(result.message || "Delete Failed", true);
        }
    } catch (error) {
        displayMessage("API failure messages: Server communication error.", true);
    }
}

// STATUS SELECT DROP-DOWN CONTROLLER: Updates specific record status securely
async function updateStatus(id, status) {
    const tokenField = document.getElementById("csrf_token_field");
    const currentCsrfToken = tokenField ? tokenField.value : "";

    try {
        const response = await fetch("api.php", {
            method: "PUT",
            headers: { 
                "Content-Type": "application/json",
                // 🛡️ HIDDEN INPUT SHIFT TUNNEL: Pass token inside headers payload structure
                "X-CSRF-Token": currentCsrfToken
            },
            body: JSON.stringify({ id: id, status: status, action: "status_update" })
        });

        const result = await response.json();
        if (response.ok) {
            displayMessage(result.message, false);
            loadAppointments(id);
        } else {
            displayMessage(result.message || "Status Update Failed", true);
        }
    } catch (error) {
        displayMessage("API failure messages: Connection broken.", true);
    }
}

// LIVE FILTER SEARCH: Real-time UI search mechanism without server requests
function searchAppointments() {
    const value = document.getElementById("searchInput").value.toLowerCase();
    const rows = document.querySelectorAll("#appointmentTable tr");
    rows.forEach(row => {
        const text = row.innerText.toLowerCase();
        row.style.display = text.includes(value) ? "" : "none";
    });
}