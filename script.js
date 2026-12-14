
const pageContent = document.getElementById("pageContent");
const loginModal = document.getElementById("loginModal");
const registerModal = document.getElementById("registerModal");

const openLoginBtn = document.getElementById("openLoginBtn");
const closeLoginBtn = document.getElementById("closeLoginBtn");
const closeRegisterBtn = document.getElementById("closeRegisterBtn");

const openRegisterLink = document.getElementById("openRegisterLink");
const openLoginLink = document.getElementById("openLoginLink");

function openModal(modal) {
    modal.classList.add("active");
    pageContent.classList.add("blurred");
}

function closeModal(modal) {
    modal.classList.remove("active");

    if (!loginModal.classList.contains("active") &&
        !registerModal.classList.contains("active")) {
        pageContent.classList.remove("blurred");
    }
}

const showLogin = () => {
    openModal(loginModal);
};

openLoginBtn.addEventListener("click", showLogin);

closeLoginBtn.addEventListener("click", () => {
    closeModal(loginModal);
});

closeRegisterBtn.addEventListener("click", () => {
    closeModal(registerModal);
});

openRegisterLink.addEventListener("click", (event) => {
    event.preventDefault();
    closeModal(loginModal);
    openModal(registerModal);
});

openLoginLink.addEventListener("click", (event) => {
    event.preventDefault();
    closeModal(registerModal);
    openModal(loginModal);
});

document.querySelectorAll(".modal-overlay").forEach((modal) => {
    modal.addEventListener("click", (event) => {
        if (event.target === modal) {
            closeModal(modal);
        }
    });
});

document.addEventListener("keydown", (event) => {
    if (event.key === "Escape") {
        closeModal(loginModal);
        closeModal(registerModal);
    }
});

/* TAMPILKAN PASSWORD LOGIN */

const passwordInput = document.getElementById("password");
const togglePasswordBtn = document.getElementById("togglePasswordBtn");

togglePasswordBtn.addEventListener("click", () => {
    passwordInput.type =
        passwordInput.type === "password" ? "text" : "password";

    togglePasswordBtn.textContent =
        passwordInput.type === "password" ? "👁" : "🙈";
});

/* TAMPILKAN PASSWORD REGISTER */

const registerPassword = document.getElementById("registerPassword");
const toggleRegisterPasswordBtn =
    document.getElementById("toggleRegisterPasswordBtn");

toggleRegisterPasswordBtn.addEventListener("click", () => {
    registerPassword.type =
        registerPassword.type === "password" ? "text" : "password";

    toggleRegisterPasswordBtn.textContent =
        registerPassword.type === "password" ? "👁" : "🙈";
});

/* KONFIRMASI PASSWORD */

const registerForm = document.getElementById("registerForm");
const loginForm = document.getElementById("loginForm");
const confirmPassword = document.getElementById("confirmPassword");

async function submitAuthForm(form, action) {
    const submitButton = form.querySelector('button[type="submit"]');
    const formData = new FormData(form);
    formData.set("action", action);
    submitButton.disabled = true;

    try {
        const response = await fetch(new URL("koneksiiw/auth.php", window.location.href), {
            method: "POST",
            body: formData,
            credentials: "same-origin"
        });

        if (!(response.headers.get("content-type") || "").includes("application/json")) {
            throw new Error("Server tidak mengembalikan respons JSON. Periksa endpoint PHP.");
        }

        const result = await response.json();

        if (!response.ok || !result.success) {
            throw new Error(result.message || "Permintaan tidak berhasil.");
        }

        return result;
    } finally {
        submitButton.disabled = false;
    }
}

loginForm.addEventListener("submit", async (event) => {
    event.preventDefault();

    try {
        const result = await submitAuthForm(loginForm, "login");

        if (result.role === "user") {
            window.location.assign(
                new URL("dashboard_user.php", window.location.href).href
            );
            return;
        }

        const roleName = result.role === "admin" ? "Admin" : "User";
        alert(`${result.message} Selamat datang, ${result.username} (${roleName}).`);
        closeModal(loginModal);
        openLoginBtn.textContent = result.username;
        loginForm.reset();
    } catch (error) {
        alert(error.message || "Tidak dapat menghubungi server. Pastikan Apache dan MySQL XAMPP aktif.");
    }
});

registerForm.addEventListener("submit", async (event) => {
    event.preventDefault();

    if (registerPassword.value !== confirmPassword.value) {
        alert("Password dan konfirmasi password tidak sama!");
        confirmPassword.focus();
        return;
    }

    try {
        const result = await submitAuthForm(registerForm, "register");
        alert(result.message);
        closeModal(registerModal);
        openModal(loginModal);
        document.getElementById("username").value =
            document.getElementById("registerUsername").value.trim();
        registerForm.reset();
    } catch (error) {
        alert(error.message || "Tidak dapat menghubungi server. Pastikan Apache dan MySQL XAMPP aktif.");
    }
});

/* TOMBOL MULAI PERJALANAN */

document.getElementById("startJourneyBtn").addEventListener("click", showLogin);
