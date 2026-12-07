
const menuToggle = document.getElementById("menuToggle");
const sidebar = document.getElementById("sidebar");
const overlay = document.getElementById("sidebarOverlay");


function abrirMenu() {
    sidebar.classList.add("open");
    overlay.classList.add("visible");
}

function fecharMenu() {
    sidebar.classList.remove("open");
    overlay.classList.remove("visible");
}


menuToggle.addEventListener("click", abrirMenu);

overlay.addEventListener("click", fecharMenu);



document.addEventListener("DOMContentLoaded", function () {

    const links = document.querySelectorAll('a[href*="pagina="]');

    links.forEach(function (link) {

        link.addEventListener("click", function (event) {

            if (
                event.ctrlKey ||
                event.shiftKey ||
                event.altKey ||
                event.metaKey ||
                link.target === "_blank" ||
                link.hasAttribute("download")
            ) {
                return;
            }

            const destino = new URL(link.href, window.location.href);

            if (
                destino.origin !== window.location.origin ||
                destino.pathname !== window.location.pathname ||
                !destino.searchParams.has("pagina")
            ) {
                return;
            }

            event.preventDefault();

            document.body.classList.add("jaboo-saindo");

            const tempo = window.matchMedia(
                "(prefers-reduced-motion: reduce)"
            ).matches ? 0 : 210;

            setTimeout(function () {
                window.location.href = destino.href;
            }, tempo);

        });

    });

});