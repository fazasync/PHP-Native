// Buku Tamu Digital — UX kecil: penghitung karakter, konfirmasi hapus, flash auto-hilang.
(function () {
    "use strict";

    // Penghitung karakter pesan
    document.querySelectorAll("[data-counter]").forEach(function (field) {
        var output = document.querySelector("[data-counter-output]");
        if (!output) return;

        var max = Number(field.getAttribute("maxlength")) || 500;

        function update() {
            output.textContent = String(field.value.length);
            output.parentElement.classList.toggle("is-near", field.value.length >= max - 50);
        }

        field.addEventListener("input", update);
        update();
    });

    // Konfirmasi sebelum menghapus
    document.querySelectorAll("form[data-confirm]").forEach(function (form) {
        form.addEventListener("submit", function (event) {
            if (!window.confirm(form.getAttribute("data-confirm"))) {
                event.preventDefault();
            }
        });
    });

    // Flash hilang sendiri (tanpa menghilangkan aksesibilitas: cukup memudar)
    document.querySelectorAll(".flash").forEach(function (flash) {
        window.setTimeout(function () {
            flash.classList.add("is-leaving");
        }, 6000);
    });
})();
