<script setup>
import { useForm, usePage } from '@inertiajs/vue3';

const page = usePage();
const form = useForm({
    usuario: '',
    contrasena: '',
});

function submit() {
    form.post('/login', {
        onFinish: () => form.reset('contrasena'),
    });
}
</script>

<template>
    <div class="login-wrap">
        <div class="login-box">
            <div class="login-logo">
                <div class="icon">🛒</div>
                <h1 style="font-size:30px">Minimarket POS</h1>
                <p class="muted" style="margin:4px 0 0">Sistema de Punto de Venta</p>
            </div>
            <div class="card" style="padding:26px">
                <h2 style="font-size:19px;margin-bottom:16px">Iniciar Sesión</h2>
                <p v-if="page.props.flash?.success" class="alert success">{{ page.props.flash.success }}</p>
                <form @submit.prevent="submit">
                    <div class="field">
                        <label class="lbl" for="usuario">Usuario</label>
                        <input
                            id="usuario"
                            v-model="form.usuario"
                            type="text"
                            required
                            autofocus
                            autocomplete="username"
                            placeholder="Ingresa tu usuario"
                        >
                        <p v-if="form.errors.usuario" class="err">{{ form.errors.usuario }}</p>
                    </div>
                    <div class="field">
                        <label class="lbl" for="contrasena">Contraseña</label>
                        <input
                            id="contrasena"
                            v-model="form.contrasena"
                            type="password"
                            required
                            autocomplete="current-password"
                            placeholder="Ingresa tu contraseña"
                        >
                        <p v-if="form.errors.contrasena" class="err">{{ form.errors.contrasena }}</p>
                    </div>
                    <button type="submit" class="btn primary btn-block lg" :disabled="form.processing">
                        {{ form.processing ? 'Ingresando…' : 'Iniciar Sesión' }}
                    </button>
                </form>
                <p class="muted small" style="margin-top:14px;text-align:center">
                    Demo local: <b>demo/demo</b> · <b>admin/admin</b> · Cajeros: <b>elias/elias</b>, <b>roger/roger</b>
                </p>
            </div>
            <p class="muted small" style="text-align:center;margin-top:18px">Minimarket POS v1.0 — Sistema local (Laragon)</p>
        </div>
    </div>
</template>

<style scoped>
.login-wrap { min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; background: #0f172a; color: #f8fafc; }
.login-box { width: 100%; max-width: 420px; }
.login-logo { text-align: center; margin-bottom: 22px; }
.login-logo .icon { width: 64px; height: 64px; border-radius: 18px; background: #3b82f6; margin: 0 auto 12px; display: flex; align-items: center; justify-content: center; font-size: 30px; box-shadow: 0 14px 34px rgba(59,130,246,.35); }
.login-logo h1 { margin: 0; }
.card { background: #1e293b; border: 1px solid #334155; border-radius: 16px; }
.card h2 { margin: 0; }
.muted { color: #94a3b8; } .small { font-size: 12px; }
.alert { border-radius: 12px; padding: 11px 14px; margin-bottom: 14px; font-weight: 600; }
.alert.success { background: rgba(16,185,129,.15); border: 1px solid #10b981; color: #34d399; }
.field { margin-bottom: 12px; }
.lbl { display: block; font-size: 12px; font-weight: 700; color: #94a3b8; margin-bottom: 5px; text-transform: uppercase; letter-spacing: .04em; }
input { background: #0f172a; border: 1px solid #334155; color: #f8fafc; border-radius: 11px; padding: 9px 12px; font: inherit; font-size: 13px; width: 100%; }
input:focus { outline: none; border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59,130,246,.18); }
.err { margin: 5px 0 0; font-size: 12px; color: #f87171; }
.btn { display: inline-flex; align-items: center; justify-content: center; gap: 7px; border: 1px solid transparent; border-radius: 11px; padding: 9px 15px; font-weight: 700; font-size: 13px; cursor: pointer; font-family: inherit; }
.btn.primary { background: #3b82f6; border-color: #3b82f6; color: #fff; box-shadow: 0 6px 18px rgba(59,130,246,.25); }
.btn.primary:hover { filter: brightness(1.12); }
.btn.lg { padding: 13px 20px; font-size: 15px; }
.btn-block { width: 100%; }
.btn:disabled { opacity: .5; cursor: not-allowed; }
</style>
