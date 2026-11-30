const GuestComponent = () => import("../../components/admin/guests/GuestComponent");
const GuestListComponent = () => import("../../components/admin/guests/GuestListComponent");
const GuestShowComponent = () => import("../../components/admin/guests/GuestShowComponent");
const GuestOrderDetailsComponent = () => import("../../components/admin/guests/GuestOrderDetailsComponent");

export default [
    {
        path: "/admin/guests",
        component: GuestComponent,
        name: "admin.guests",
        redirect: { name: "admin.guests.list" },
        meta: {
            isFrontend: false,
            auth: true,
            permissionUrl: "guests",
            breadcrumb: "guests",
        },
        children: [
            {
                path: "",
                component: GuestListComponent,
                name: "admin.guests.list",
                meta: {
                    isFrontend: false,
                    auth: true,
                    permissionUrl: "guests",
                    breadcrumb: "",
                },
            },
            {
                path: "show/:id",
                component: GuestShowComponent,
                name: "admin.guests.show",
                meta: {
                    isFrontend: false,
                    auth: true,
                    permissionUrl: "guests",
                    breadcrumb: "view",
                },
            },
            {
                path: "show/:id/:orderId",
                component: GuestOrderDetailsComponent,
                name: "admin.guests.order.details",
                meta: {
                    isFrontend: false,
                    auth: true,
                    permissionUrl: "guests",
                    breadcrumb: "order_details",
                },
            },
        ],
    },
];
