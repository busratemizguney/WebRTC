// server.js - TÜM SORGULARI VE BAĞLANTILARI DURULANMIŞ NİHAİ ARKA PLAN MOTORU
require('dotenv').config();
const express = require('express');
const http = require('http');
const cors = require('cors');
const { Server } = require('socket.io');
const authRoutes = require('./routes/authRoutes');
const db = require('./config/db');

const app = express();
const server = http.createServer(app);

app.use(cors({ origin: "*" }));
app.use(express.json());

app.use('/api/auth', authRoutes);

app.get('/', (req, res) => {
    res.send('Backend Sunucusu Aktif ve Stabil Çalışıyor!');
});

const io = new Server(server, {
    cors: { origin: "*", methods: ["GET", "POST"] }
});

let onlineUsers = {}; 

function emitAllOnlineUsers() {
    const userList = Object.keys(onlineUsers).map(id => ({
        id: id,
        username: onlineUsers[id].username
    }));
    io.emit('update_online_users', userList);
}

function emitUsersInRoom(roomName) {
    const usersInRoom = Object.values(onlineUsers)
        .filter(u => u.currentRoom === roomName)
        .map(u => ({ username: u.username }));
    
    io.to(roomName).emit('update_room_users', usersInRoom);
}

io.on('connection', (socket) => {
    console.log('Kullanıcı bağlandı:', socket.id);

    socket.on('user_connected', async (userData) => {
        socket.userId = userData.id;
        socket.username = userData.username;
        
        onlineUsers[userData.id] = { 
            socketId: socket.id, 
            username: userData.username, 
            currentRoom: '#genel' 
        };

        emitAllOnlineUsers();
        emitUsersInRoom('#genel');

        try {
            const [rooms] = await db.query('SELECT room_name FROM rooms');
            socket.emit('init_rooms', rooms.map(r => r.room_name));
        } catch (err) {
            console.error(err);
        }
    });

    socket.on('create_room', async (roomName) => {
        let formattedRoom = roomName.startsWith('#') ? roomName : '#' + roomName;
        formattedRoom = formattedRoom.trim().toLowerCase();
        try {
            const [existing] = await db.query('SELECT id FROM rooms WHERE room_name = ?', [formattedRoom]);
            if (existing.length === 0) {
                await db.query('INSERT INTO rooms (room_name) VALUES (?)', [formattedRoom]);
                io.emit('room_created', formattedRoom);
            }
        } catch (err) {
            console.error(err);
        }
    });

    socket.on('join_room', async (roomName) => {
        const oldRoom = onlineUsers[socket.userId]?.currentRoom;

        const currentRooms = Array.from(socket.rooms);
        currentRooms.forEach(room => {
            if (room !== socket.id) { socket.leave(room); }
        });

        socket.join(roomName);
        if (onlineUsers[socket.userId]) {
            onlineUsers[socket.userId].currentRoom = roomName;
        }

        if (oldRoom && oldRoom !== roomName && !oldRoom.startsWith('private_')) {
            emitUsersInRoom(oldRoom);
        }
        if (!roomName.startsWith('private_')) {
            emitUsersInRoom(roomName);
        }

        // MESAJ YÜKLEME SORGUSU DÜZELTİLDİ
        try {
            const [rooms] = await db.query('SELECT id FROM rooms WHERE room_name = ?', [roomName]);
            if (rooms.length > 0) {
                const roomId = rooms[0].id;
                const [messages] = await db.query(
                    `SELECT m.message_text, m.sent_at, u.username 
                     FROM messages m 
                     JOIN users u ON m.sender_id = u.id 
                     WHERE m.room_id = ?
                     ORDER BY m.sent_at ASC LIMIT 50`, [roomId]
                );
                socket.emit('room_history', messages);
            }
        } catch (err) {
            console.error(err);
        }
    });

    socket.on('join_private_chat', async (targetUserId) => {
        if (onlineUsers[socket.userId]) {
            onlineUsers[socket.userId].currentRoom = 'private_' + targetUserId;
        }
        try {
            const [privateMsgs] = await db.query(
                `SELECT m.message_text, m.sent_at, u.username 
                 FROM messages m 
                 JOIN users u ON m.sender_id = u.id 
                 WHERE (m.sender_id = ? AND m.receiver_id = ?) 
                    OR (m.sender_id = ? AND m.receiver_id = ?)
                 ORDER BY m.sent_at ASC LIMIT 50`, 
                 [socket.userId, targetUserId, targetUserId, socket.userId]
            );
            socket.emit('room_history', privateMsgs);
        } catch (err) {
            console.error(err);
        }
    });

    socket.on('send_room_message', async (data) => {
        const { roomName, messageText } = data;
        try {
            const [rooms] = await db.query('SELECT id FROM rooms WHERE room_name = ?', [roomName]);
            if (rooms.length > 0) {
                const roomId = rooms[0].id;
                await db.query(
                    'INSERT INTO messages (sender_id, room_id, message_text) VALUES (?, ?, ?)',
                    [socket.userId, roomId, messageText]
                );
                
                // Geri yayında hata olmaması için doğrudan odaya fırlatıyoruz
                io.to(roomName).emit('receive_message', {
                    username: socket.username,
                    message_text: messageText,
                    sent_at: new Date(),
                    roomName: roomName
                });
            }
        } catch (err) {
            console.error(err);
        }
    });

    socket.on('send_private_message', async (data) => {
        const { targetUserId, messageText } = data;
        try {
            await db.query(
                'INSERT INTO messages (sender_id, receiver_id, message_text) VALUES (?, ?, ?)',
                [socket.userId, targetUserId, messageText]
            );

            const msgPayload = {
                senderId: socket.userId,
                username: socket.username,
                message_text: messageText,
                sent_at: new Date()
            };

            socket.emit('receive_private_message', msgPayload);

            const targetUser = onlineUsers[targetUserId];
            if (targetUser) {
                io.to(targetUser.socketId).emit('receive_private_message', msgPayload);
            }
        } catch (err) {
            console.error(err);
        }
    });

    // WEBRTC SIGNALING
    socket.on('call_user', (data) => {
        const { targetUsername, offer } = data;
        const targetUser = Object.values(onlineUsers).find(u => u.username === targetUsername);
        if (targetUser) { io.to(targetUser.socketId).emit('incoming_call', { fromUsername: socket.username, offer: offer }); }
    });

    socket.on('answer_call', (data) => {
        const { targetUsername, answer } = data;
        const targetUser = Object.values(onlineUsers).find(u => u.username === targetUsername);
        if (targetUser) { io.to(targetUser.socketId).emit('call_answered', { answer: answer }); }
    });

    socket.on('ice_candidate', (data) => {
        const { targetUsername, candidate } = data;
        const targetUser = Object.values(onlineUsers).find(u => u.username === targetUsername);
        if (targetUser) { io.to(targetUser.socketId).emit('receive_ice_candidate', { candidate: candidate }); }
    });

    socket.on('end_call', (data) => {
        const { targetUsername } = data;
        const targetUser = Object.values(onlineUsers).find(u => u.username === targetUsername);
        if (targetUser) { io.to(targetUser.socketId).emit('call_ended'); }
    });

    socket.on('disconnect', () => {
        if (socket.userId) {
            const lastRoom = onlineUsers[socket.userId]?.currentRoom;
            delete onlineUsers[socket.userId];
            emitAllOnlineUsers();
            if (lastRoom && !lastRoom.startsWith('private_')) {
                emitUsersInRoom(lastRoom);
            }
        }
    });
});

const PORT = process.env.PORT || 5000;
server.listen(PORT, () => {
    console.log(`Backend sunucusu stabilizasyon modunda çalışıyor.`);
});