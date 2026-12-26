const { default: makeWASocket, DisconnectReason, useMultiFileAuthState } = require('@whiskeysockets/baileys');
const qrcode = require('qrcode-terminal');
const pool = require('./database');
const path = require('path');

async function startBot() {
    const authFolder = path.join(__dirname, 'auth');
    const { state, saveCreds } = await useMultiFileAuthState(authFolder);
    const sock = makeWASocket({ printQRInTerminal: true, auth: state, browser: ['JHUNTITU Bot', 'Chrome', '1.0.0'] });

    sock.ev.on('connection.update', async ({ connection, lastDisconnect, qr }) => {
        if (qr) qrcode.generate(qr, { small: true });
        if (connection === 'close' && lastDisconnect.error?.output?.statusCode !== DisconnectReason.loggedOut) setTimeout(startBot, 2000);
    });
    sock.ev.on('creds.update', saveCreds);
    sock.ev.on('messages.upsert', async ({ messages }) => {
        const msg = messages[0];
        if (!msg.message || msg.key.fromMe) return;
        await processCommand(sock, msg.key.remoteJid, msg.message.conversation || msg.message.extendedTextMessage?.text || '');
    });
}

async function processCommand(sock, from, body) {
    const cmd = body.toLowerCase().trim();
    try {
        if (cmd === '/ayuda' || cmd === 'hola') {
            await sock.sendMessage(from, { text: `👋 ¡Hola! Soy el asistente de JHUNTITU.\n\n• /stock - Ver productos\n• /rastrear JH-26-0045 - Estado pedido\n• /personalizado - Crear pedido a medida\n• /contacto - Asesor humano` });
        } 
        else if (cmd === '/stock') {
            const [rows] = await pool.query("SELECT nombre, precio_base FROM productos WHERE estado_sistema='activo' LIMIT 5");
            let msg = '📦 *PRODUCTOS*\n\n';
            rows.forEach(r => msg += `• *${r.nombre}* | Bs. ${r.precio_base}\n`);
            await sock.sendMessage(from, { text: msg || '❌ Sin stock.' });
        } 
        else if (cmd.startsWith('/rastrear')) {
            const codeMatch = cmd.match(/JH-\d{2}-\d{3,4}/i);
            if (!codeMatch) { await sock.sendMessage(from, { text: '⚠️ Usa: /rastrear JH-26-0045' }); return; }
            const [rows] = await pool.query("SELECT tracking_code, estado, total, adelanto FROM pedidos WHERE tracking_code = ?", [codeMatch[0].toUpperCase()]);
            if (!rows.length) { await sock.sendMessage(from, { text: '❌ Pedido no encontrado.' }); return; }
            const p = rows[0];
            await sock.sendMessage(from, { text: `📦 *${p.tracking_code}*\nEstado: ${p.estado}\nTotal: Bs. ${p.total}\nRestante: Bs. ${p.total - p.adelanto}` });
        } 
        else if (cmd === '/sucursal') {
            const [rows] = await pool.query("SELECT nombre, direccion_completa FROM sucursales WHERE estado='activo'");
            let msg = '🏪 *SUCURSALES*\n\n';
            rows.forEach(s => msg += `• *${s.nombre}*\n${s.direccion_completa || ''}\n\n`);
            await sock.sendMessage(from, { text: msg });
        }
        // 🔹 NUEVO: Flujo de pedido personalizado integrado en el bot
        else if (cmd.includes('personalizado') || cmd === '/personalizado') {
            await sock.sendMessage(from, { 
                text: `🎨 *PEDIDO PERSONALIZADO*\n\nResponde en este orden:\n1️⃣ Medidas (ej: 80x160)\n2️⃣ Tipo bordado (Liso/Hilo/Relieve)\n3️⃣ Descripción del diseño\n4️⃣ Sucursal de recogida\n\n Te enviaré una imagen de referencia con IA antes de confirmar.` 
            });
        }
        else if (cmd === '/contacto') {
            await sock.sendMessage(from, { text: '📞 Contacto: 73039715\n🕒 Lun-Sáb 9-18h' });
        } else {
            await sock.sendMessage(from, { text: 'No entendí. Escribe /ayuda.' });
        }
    } catch (err) {
        console.error(err);
        await sock.sendMessage(from, { text: '⚠️ Error temporal.' });
    }
}

startBot().catch(console.error);