<?php
/**
 * Admin Users Management Page
 * Requires admin authentication
 */

// Start session and check authentication
session_start();

// Check if user is logged in and is admin
$token = $_COOKIE['token'] ?? $_SESSION['token'] ?? null;

if (!$token) {
    header('Location: /');
    exit;
}

// Verify token and role
require_once __DIR__ . '/api/config/JWTHandler.php';
require_once __DIR__ . '/api/config/Database.php';

try {
    $userData = JWTHandler::verifyToken($token);

    if (!$userData || $userData['role'] !== 'admin') {
        header('Location: /');
        exit;
    }
} catch (Exception $e) {
    header('Location: /');
    exit;
}
?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=0">
    <title>Gerenciar Usuários | Premium LMS</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Lexend:wght@300;400;500;600;700;800;900&display=swap"
        rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap"
        rel="stylesheet">

    <style>
        :root {
            --primary: #135bec;
            --primary-rgb: 19, 91, 236;
        }

        .theme-red {
            --primary: #991b1b;
            --primary-rgb: 153, 27, 27;
        }

        .material-symbols-outlined {
            font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24;
        }

        body {
            font-family: 'Lexend', sans-serif;
            -webkit-tap-highlight-color: transparent;
        }

        .dark .bg-surface-dark {
            background-color: #111318;
        }
    </style>

    <script>
        const savedTheme = localStorage.getItem('lms-theme') || 'dark';
        const savedAccent = localStorage.getItem('lms-accent') || 'blue';
        if (savedTheme === 'dark') document.documentElement.classList.add('dark');
        if (savedAccent === 'red') document.documentElement.classList.add('theme-red');

        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        primary: 'var(--primary)',
                        'bg-dark': '#0b0e14',
                        'surface-dark': '#111318',
                        'border-dark': '#282e39',
                    }
                }
            }
        }
    </script>
</head>

<body
    class="bg-slate-50 dark:bg-bg-dark text-slate-900 dark:text-slate-100 min-h-screen transition-colors duration-300">
    <div class="min-h-screen p-4 md:p-8">
        <div class="max-w-7xl mx-auto">
            <!-- Navigation / Back Button -->
            <div class="mb-6">
                <a href="/"
                    class="inline-flex items-center text-sm font-medium text-slate-500 hover:text-primary transition-colors dark:text-slate-400 dark:hover:text-primary">
                    <span class="material-symbols-outlined mr-1 text-sm">arrow_back</span>
                    Voltar para o Dashboard
                </a>
            </div>

            <!-- Header -->
            <div class="mb-8 flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl md:text-3xl font-extrabold tracking-tight">Gerenciar Usuários</h1>
                    <p class="text-slate-500 dark:text-slate-400 mt-1 flex items-center">
                        <span class="material-symbols-outlined mr-2 text-primary">admin_panel_settings</span>
                        Controle de acesso à plataforma administrativa
                    </p>
                </div>
                <button onclick="openAddModal()"
                    class="bg-primary hover:bg-blue-700 text-white px-6 py-3 rounded-2xl font-bold transition shadow-lg shadow-blue-500/20 active:scale-95 flex items-center justify-center">
                    <span class="material-symbols-outlined mr-2">add</span>
                    Novo Administrador
                </button>
            </div>

            <!-- Main Content Card -->
            <div
                class="bg-white dark:bg-surface-dark rounded-3xl shadow-premium border border-slate-200 dark:border-border-dark overflow-hidden">
                <div class="overflow-x-auto custom-scrollbar">
                    <table class="min-w-full divide-y divide-slate-100 dark:divide-border-dark">
                        <thead class="bg-slate-50/50 dark:bg-slate-800/20">
                            <tr>
                                <th
                                    class="px-6 py-4 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">
                                    Usuário</th>
                                <th
                                    class="px-6 py-4 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">
                                    Email</th>
                                <th
                                    class="px-6 py-4 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">
                                    Status</th>
                                <th
                                    class="px-6 py-4 text-left text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">
                                    Cadastro</th>
                                <th
                                    class="px-6 py-4 text-right text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">
                                    Ações</th>
                            </tr>
                        </thead>
                        <tbody id="adminsTableBody" class="divide-y divide-slate-100 dark:divide-border-dark">
                            <!-- Dynamic content -->
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Add/Edit Modal -->
    <div id="adminModal" class="hidden fixed inset-0 bg-slate-950/60 backdrop-blur-sm flex items-center justify-center z-50 p-4 transition-all duration-300">
        <div class="bg-white dark:bg-surface-dark rounded-[2.5rem] shadow-2xl max-w-md w-full overflow-hidden border border-slate-200 dark:border-border-dark animate-slide-up">
            <div class="p-8">
                <div class="flex justify-between items-center mb-8">
                    <h2 id="modalTitle" class="text-2xl font-black tracking-tight">Novo Administrador</h2>
                    <button onclick="closeModal()" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 transition-colors">
                        <span class="material-symbols-outlined">close</span>
                    </button>
                </div>
                <form id="adminForm" onsubmit="saveAdmin(event)" class="space-y-6">
                    <div>
                        <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-widest mb-2 ml-1">Nome Completo</label>
                        <input type="text" id="adminName" required
                            class="w-full px-5 py-4 bg-slate-50 dark:bg-slate-800/50 border-none rounded-2xl focus:ring-2 focus:ring-primary font-medium transition-all"
                            placeholder="Ex: João Silva">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-widest mb-2 ml-1">E-mail de Acesso</label>
                        <input type="email" id="adminEmail" required
                            class="w-full px-5 py-4 bg-slate-50 dark:bg-slate-800/50 border-none rounded-2xl focus:ring-2 focus:ring-primary font-medium transition-all"
                            placeholder="exemplo@email.com">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-widest mb-2 ml-1">Senha</label>
                        <input type="password" id="adminPassword"
                            class="w-full px-5 py-4 bg-slate-50 dark:bg-slate-800/50 border-none rounded-2xl focus:ring-2 focus:ring-primary font-medium transition-all"
                            placeholder="••••••••">
                        <p class="text-[10px] font-medium text-slate-400 mt-2 ml-1" id="passwordHint">Mínimo 6 caracteres</p>
                    </div>
                    <div class="flex gap-3 pt-4">
                        <button type="button" onclick="closeModal()"
                            class="flex-1 px-6 py-4 border border-slate-200 dark:border-border-dark rounded-2xl font-bold hover:bg-slate-50 dark:hover:bg-slate-800 transition-all active:scale-95">
                            Cancelar
                        </button>
                        <button type="submit"
                            class="flex-1 px-6 py-4 bg-primary text-white rounded-2xl font-bold hover:bg-blue-700 transition-all shadow-lg shadow-blue-500/20 active:scale-95">
                            Salvar
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        const API_URL = '/api';
        let currentAdminId = null;
        let authToken = '<?php echo $token; ?>';

        // Load admins on page load
        document.addEventListener('DOMContentLoaded', loadAdmins);

        async function loadAdmins() {
            try {
                const response = await fetch(`${API_URL}/admin/admins`, {
                    headers: {
                        'Authorization': `Bearer ${authToken}`
                    }
                });

                if (!response.ok) throw new Error('Erro ao carregar administradores');

                const data = await response.json();
                renderAdmins(data.admins);
            } catch (error) {
                alert('Erro ao carregar administradores: ' + error.message);
            }
        }

        function renderAdmins(admins) {
            const tbody = document.getElementById('adminsTableBody');
            tbody.innerHTML = admins.map(admin => `
                <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/10 transition-colors">
                    <td class="px-6 py-4 whitespace-nowrap">
                        <div class="flex items-center">
                            <div class="h-8 w-8 rounded-full bg-primary/10 flex items-center justify-center text-primary font-bold text-sm mr-3">
                                ${admin.name.charAt(0).toUpperCase()}
                            </div>
                            <div class="text-sm font-semibold text-slate-900 dark:text-slate-100">${admin.name}</div>
                        </div>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-slate-600 dark:text-slate-400">
                        ${admin.email}
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        <span class="px-2.5 py-1 inline-flex text-xs leading-5 font-bold rounded-full ${admin.status === 'active' ? 'bg-green-100/10 text-green-600' : 'bg-red-100/10 text-red-600'}">
                            ${admin.status === 'active' ? 'Ativo' : 'Inativo'}
                        </span>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-slate-500 dark:text-slate-400">
                        ${new Date(admin.created_at).toLocaleDateString('pt-BR')}
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                        <div class="flex items-center justify-end gap-2">
                            <button onclick="toggleStatus(${admin.id})" class="p-2 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-xl transition-colors text-slate-500 hover:text-primary" title="Ativar/Desativar">
                                <span class="material-symbols-outlined text-sm">power_settings_new</span>
                            </button>
                            <button onclick="editAdmin(${admin.id}, '${admin.name.replace(/'/g, "\\'")}', '${admin.email}')" class="p-2 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-xl transition-colors text-slate-500 hover:text-indigo-600" title="Editar">
                                <span class="material-symbols-outlined text-sm">edit</span>
                            </button>
                            <button onclick="deleteAdmin(${admin.id})" class="p-2 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-xl transition-colors text-slate-500 hover:text-red-600" title="Deletar">
                                <span class="material-symbols-outlined text-sm">delete</span>
                            </button>
                        </div>
                    </td>
                </tr>
            `).join('');
        }

        function openAddModal() {
            currentAdminId = null;
            document.getElementById('modalTitle').textContent = 'Novo Administrador';
            document.getElementById('adminForm').reset();
            document.getElementById('adminPassword').required = true;
            document.getElementById('passwordHint').textContent = 'Mínimo 6 caracteres';
            document.getElementById('adminModal').classList.remove('hidden');
        }

        function editAdmin(id, name, email) {
            currentAdminId = id;
            document.getElementById('modalTitle').textContent = 'Editar Administrador';
            document.getElementById('adminName').value = name;
            document.getElementById('adminEmail').value = email;
            document.getElementById('adminPassword').value = '';
            document.getElementById('adminPassword').required = false;
            document.getElementById('passwordHint').textContent = 'Deixe em branco para manter a senha atual';
            document.getElementById('adminModal').classList.remove('hidden');
        }

        function closeModal() {
            document.getElementById('adminModal').classList.add('hidden');
        }

        async function saveAdmin(event) {
            event.preventDefault();

            const name = document.getElementById('adminName').value;
            const email = document.getElementById('adminEmail').value;
            const password = document.getElementById('adminPassword').value;

            const data = { name, email };
            if (password) data.password = password;

            try {
                const url = currentAdminId
                    ? `${API_URL}/admin/admins/${currentAdminId}`
                    : `${API_URL}/admin/admins`;

                const method = currentAdminId ? 'PUT' : 'POST';

                const response = await fetch(url, {
                    method,
                    headers: {
                        'Content-Type': 'application/json',
                        'Authorization': `Bearer ${authToken}`
                    },
                    body: JSON.stringify(data)
                });

                if (!response.ok) {
                    const error = await response.json();
                    throw new Error(error.error || 'Erro ao salvar administrador');
                }

                closeModal();
                loadAdmins();
                // alert(currentAdminId ? 'Administrador atualizado!' : 'Administrador criado!');
            } catch (error) {
                alert('Erro: ' + error.message);
            }
        }

        async function toggleStatus(id) {
            if (!confirm('Deseja alterar o status deste administrador?')) return;

            try {
                const response = await fetch(`${API_URL}/admin/admins/${id}/toggle-status`, {
                    method: 'POST',
                    headers: {
                        'Authorization': `Bearer ${authToken}`
                    }
                });

                if (!response.ok) throw new Error('Erro ao alterar status');

                loadAdmins();
                alert('Status atualizado com sucesso!');
            } catch (error) {
                alert('Erro: ' + error.message);
            }
        }

        async function deleteAdmin(id) {
            if (!confirm('Tem certeza que deseja deletar este administrador? Esta ação não pode ser desfeita.')) return;

            try {
                const response = await fetch(`${API_URL}/admin/admins/${id}`, {
                    method: 'DELETE',
                    headers: {
                        'Authorization': `Bearer ${authToken}`
                    }
                });

                if (!response.ok) {
                    const error = await response.json();
                    throw new Error(error.error || 'Erro ao deletar administrador');
                }

                loadAdmins();
                alert('Administrador removido com sucesso!');
            } catch (error) {
                alert('Erro: ' + error.message);
            }
        }
    </script>
</body>

</html>