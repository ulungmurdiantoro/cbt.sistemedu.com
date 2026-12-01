<template>
    <nav class="navbar navbar-expand-lg navbar-transparent navbar-dark navbar-theme-primary mb-4 shadow">
        <div class="container position-relative">
            <Link class="navbar-brand me-lg-3" href="/student/dashboard">
                <img class="navbar-brand-dark" src="/assets/images/logo.png" style="height:70px">
            </Link>
            <div class="collapse navbar-collapse" id="navbarCollapse">
                <ul class="navbar-nav me-auto mb-2 mb-md-0">
                </ul>
                <form class="d-flex" v-if="$page.props.auth.student">
                    <Link href="/logout" method="POST" class="btn btn-secondary shadow" as="button" @click="purgeAllDrafts">LOGOUT</Link>
                </form>
            </div>
        </div>
    </nav>
    <div class="container">
        <slot />
    </div>
    <ConnectionStatus v-if="$page.props.auth.student" />
</template>

<script>

    //import Link
    import { Link } from '@inertiajs/vue3';
    import ConnectionStatus from '../Components/Student/ConnectionStatus.vue';
    import { purgeOtherDrafts, purgeAllDrafts } from '../Support/essayDraft';

    export default {

        //register components
        components: {
            Link,
            ConnectionStatus,
        },

        // Komputer ruang ujian dipakai bergantian: cadangan ketikan esai milik peserta lain dibuang
        mounted() {
            const id = this.$page.props.auth?.student?.id;
            if (id) purgeOtherDrafts(id);
        },

        methods: {
            purgeAllDrafts,
        },

    }

</script>

<style>

</style>