const { Router } = require("pepesan");
const MenuController = require("./controller/MenuController");
const AIController = require("./controller/AIController");

const router = new Router();

// 1. Keyword Utama (Pemicu Menu Awal)
router.keyword(["menu", "halo", "00", "pilihan"], [MenuController, "mainMenu"]);

// 2. Handler Pesan Umum (Catch-all)
router.keyword("*", async (request) => {
    try {
        const menuController = new MenuController();

        // Coba eksekusi logika menu dinamis dulu.
        const menuResponse = await menuController.handleDynamicMenu(request);

        if (menuResponse) {
            return menuResponse;
        }

        const showMenuOnAnyMessage = String(process.env.BOT_SHOW_MENU_ON_ANY_MESSAGE || 'true') === 'true';
        if (showMenuOnAnyMessage) {
            return menuController.mainMenu(request);
        }

        const enableAiFallback = String(process.env.BOT_ENABLE_AI_FALLBACK || 'true') === 'true';
        if (enableAiFallback) {
            const aiController = new AIController();
            return aiController.handleIncomingMessage(request);
        }

        return menuController.mainMenu(request);
    } catch (err) {
        console.error("Router Error:", err);
        return Response.text.fromString("Maaf, saya tidak mengerti pesan tersebut. Silakan ketik *menu*.");
    }
});

module.exports = router;
