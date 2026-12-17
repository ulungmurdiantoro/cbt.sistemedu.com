/**
 * Tautan chat WhatsApp (wa.me) dari nomor HP yang diketik peserta:
 * "0812-3456 789", "+62 812…", "62812…", "812…" → https://wa.me/62812…
 * Nomor yang terlalu pendek/panjang → null (tampilkan teks biasa).
 */
export function waLink(phone) {
    let digits = String(phone ?? '').replace(/\D/g, '');
    if (digits.startsWith('0')) digits = '62' + digits.slice(1);
    else if (digits.startsWith('8')) digits = '62' + digits;
    if (digits.length < 10 || digits.length > 15) return null;

    return `https://wa.me/${digits}`;
}
