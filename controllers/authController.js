const db = require('../config/db');
const bcrypt = require('bcryptjs');

// 1. KULLANICI KAYIT (REGISTER)
exports.register = async (req, res) => {
    try {
        const { username, password } = req.body;

        if (!username || !password) {
            return res.status(400).json({ error: "Kullanıcı adı ve şifre zorunludur!" });
        }

        const [existingUser] = await db.query('SELECT * FROM users WHERE username = ?', [username]);
        if (existingUser.length > 0) {
            return res.status(400).json({ error: "Bu kullanıcı adı zaten alınmış!" });
        }

        const salt = await bcrypt.genSalt(10);
        const hashedPassword = await bcrypt.hash(password, salt);

        await db.query('INSERT INTO users (username, password_hash) VALUES (?, ?)', [username, hashedPassword]);

        res.status(201).json({ message: "Kullanıcı başarıyla kaydedildi." });
    } catch (error) {
        res.status(500).json({ error: "Sunucu hatası: " + error.message }); 
    }
};

// 2. KULLANICI GİRİŞİ (LOGIN)
exports.login = async (req, res) => {
    try {
        const { username, password } = req.body;

        if (!username || !password) {
            return res.status(400).json({ error: "Kullanıcı adı ve şifre zorunludur!" });
        }

        const [users] = await db.query('SELECT * FROM users WHERE username = ?', [username]);
        if (users.length === 0) {
            return res.status(400).json({ error: "Hatalı kullanıcı adı veya şifre!" });
        }

        const user = users[0];

        const isMatch = await bcrypt.compare(password, user.password_hash);
        if (!isMatch) {
            return res.status(400).json({ error: "Hatalı kullanıcı adı veya şifre!" });
        }

        await db.query('UPDATE users SET is_online = TRUE WHERE id = ?', [user.id]);

        res.status(200).json({
            message: "Giriş başarılı",
            user: { id: user.id, username: user.username }
        });
    } catch (error) {
        res.status(500).json({ error: "Sunucu hatası: " + error.message }); 
    }
};