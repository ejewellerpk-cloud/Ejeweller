const MixtureComponent = () => import("../../components/admin/mixtures/MixtureComponent");
const MixtureListComponent = () => import("../../components/admin/mixtures/MixtureListComponent");

export default [
    {
        path: "/admin/mixtures",
        component: MixtureComponent,
        name: "admin.mixtures",
        redirect: { name: "admin.mixtures.list" },
        meta: {
            isFrontend: false,
            auth: true,
            permissionUrl: "mixtures",
            breadcrumb: "mixtures",
        },
        children: [
            {
                path: "",
                component: MixtureListComponent,
                name: "admin.mixtures.list",
                meta: {
                    isFrontend: false,
                    auth: true,
                    permissionUrl: "mixtures",
                    breadcrumb: "",
                },
            },
        ],
    },
];
