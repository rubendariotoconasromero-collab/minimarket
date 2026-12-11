<script setup>
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { Eye, EyeOff, ShoppingCart } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import AppButton from '../../Components/ui/AppButton.vue';
import AppCard from '../../Components/ui/AppCard.vue';
import AppField from '../../Components/ui/AppField.vue';
import AppInput from '../../Components/ui/AppInput.vue';

const page = usePage();
const negocio = computed(() => page.props.negocio ?? { nombre: 'Minimarket POS', logo: '' });
const logoRoto = ref(false);
const mostrarLogo = computed(() => !!negocio.value.logo && !logoRoto.value);
watch(() => negocio.value.logo, () => { logoRoto.value = false; });
const form = useForm({
    usuario: '',
    contrasena: '',
});
const mostrarContrasena = ref(false);

function submit() {
    form.post('/login', {
        onFinish: () => form.reset('contrasena'),
    });
}
</script>

<template>
    <div class="login-shell">
        <Head :title="`Iniciar sesión · ${negocio.nombre}`" />
        <div class="login-box">
            <div class="login-brand">
                <span class="login-brand__icon">
                    <img v-if="mostrarLogo" :src="negocio.logo" alt="" class="login-brand__logo" @error="logoRoto = true">
                    <ShoppingCart v-else :size="30" />
                </span>
                <h1 class="login-brand__title">{{ negocio.nombre }}</h1>
                <p class="login-brand__sub">Sistema de punto de venta</p>
            </div>

            <AppCard class="login-card" :padding="false">
                <h2 class="login-card__title">Iniciar sesión</h2>
                <p v-if="page.props.flash?.success" class="login-alert">{{ page.props.flash.success }}</p>

                <form @submit.prevent="submit">
                    <AppField label="Usuario" for-id="usuario" :error="form.errors.usuario" class="mb-4">
                        <AppInput
                            id="usuario"
                            v-model="form.usuario"
                            type="text"
                            required
                            autofocus
                            autocomplete="username"
                            placeholder="Ingresa tu usuario"
                            :invalid="!!form.errors.usuario"
                        />
                    </AppField>

                    <AppField label="Contraseña" for-id="contrasena" :error="form.errors.contrasena" class="mb-5">
                        <div class="pass-wrap">
                            <AppInput
                                id="contrasena"
                                v-model="form.contrasena"
                                :type="mostrarContrasena ? 'text' : 'password'"
                                required
                                autocomplete="current-password"
                                placeholder="Ingresa tu contraseña"
                                :invalid="!!form.errors.contrasena"
                                class="pass-input"
                            />
                            <button
                                type="button"
                                class="pass-toggle"
                                :aria-label="mostrarContrasena ? 'Ocultar contraseña' : 'Mostrar contraseña'"
                                @click="mostrarContrasena = !mostrarContrasena"
                            >
                                <EyeOff v-if="mostrarContrasena" :size="18" />
                                <Eye v-else :size="18" />
                            </button>
                        </div>
                    </AppField>

                    <AppButton type="submit" size="lg" block :loading="form.processing">Iniciar sesión</AppButton>
                </form>

                <p v-if="page.props.app?.esLocal" class="login-demo">
                    Demo local: <b>demo/demo</b> · <b>admin/admin</b> · Cajeros: <b>elias/elias</b>, <b>roger/roger</b>
                </p>
            </AppCard>

            <p class="login-foot">{{ negocio.nombre }} v1.0 — Sistema local</p>
        </div>
    </div>
</template>

<style scoped>
.login-shell {
    min-height: 100vh; display: flex; align-items: center; justify-content: center;
    padding: 24px 16px;
    background:
        radial-gradient(700px 420px at 15% -10%, var(--brand-soft), transparent 60%),
        radial-gradient(700px 420px at 90% 110%, var(--success-soft), transparent 60%),
        var(--bg);
    color: var(--fg);
}
.login-box { width: 100%; max-width: 410px; }
.login-brand { text-align: center; margin-bottom: 24px; }
.login-brand__icon {
    width: 64px; height: 64px; margin: 0 auto 14px; border-radius: 18px;
    background: var(--brand-solid); color: var(--brand-fg);
    display: flex; align-items: center; justify-content: center;
    box-shadow: var(--shadow-lg);
}
.login-brand__logo { width: 42px; height: 42px; object-fit: contain; }
.login-brand__title { margin: 0; font-size: 28px; font-weight: 750; letter-spacing: -0.02em; }
.login-brand__sub { margin: 5px 0 0; font-size: 13.5px; color: var(--muted); }
.login-card { padding: 28px; }
.login-card__title { margin: 0 0 18px; font-size: 18px; font-weight: 700; }
.login-alert {
    margin: 0 0 14px; padding: 10px 14px; border-radius: 12px;
    background: var(--success-soft); border: 1px solid var(--success); color: var(--success-text);
    font-size: 13px; font-weight: 600;
}
.pass-wrap { position: relative; }
.pass-input :deep(.ui-input) { padding-right: 44px; }
.pass-toggle {
    position: absolute; right: 8px; top: 50%; transform: translateY(-50%);
    border: 0; background: transparent; color: var(--muted);
    padding: 6px; border-radius: 8px; cursor: pointer; display: inline-flex;
}
.pass-toggle:hover { color: var(--fg); background: var(--surface-2); }
.pass-toggle:focus-visible { outline: none; box-shadow: 0 0 0 3px var(--ring); }
.login-demo { margin: 16px 0 0; text-align: center; font-size: 12px; color: var(--muted); }
.login-foot { margin-top: 18px; text-align: center; font-size: 12px; color: var(--muted); }
</style>
