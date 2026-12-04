const ReviewComponent = () =>
    import("../../components/admin/reviews/ReviewComponent");
const ReviewListComponent = () =>
    import("../../components/admin/reviews/ReviewListComponent");
const ReviewShowComponent = () =>
    import("../../components/admin/reviews/ReviewShowComponent");
const ReviewCreateComponent = () =>
    import("../../components/admin/reviews/ReviewCreateComponent");
const ReviewGeneratorComponent = () =>
    import("../../components/admin/reviews/ReviewGeneratorComponent");

export default [
    {
        path: "/admin/reviews",
        component: ReviewComponent,
        name: "admin.review",
        redirect: { name: "admin.review.list" },
        meta: {
            isFrontend: false,
            auth: true,
            permissionUrl: "reviews",
            breadcrumb: "reviews",
        },
        children: [
            {
                path: "",
                component: ReviewListComponent,
                name: "admin.review.list",
                meta: {
                    isFrontend: false,
                    auth: true,
                    permissionUrl: "reviews",
                    breadcrumb: "",
                },
            },
            {
                path: "create",
                component: ReviewCreateComponent,
                name: "admin.review.create",
                meta: {
                    isFrontend: false,
                    auth: true,
                    permissionUrl: "reviews",
                    breadcrumb: "add",
                },
            },
            {
                path: "generate",
                component: ReviewGeneratorComponent,
                name: "admin.review.generate",
                meta: {
                    isFrontend: false,
                    auth: true,
                    permissionUrl: "reviews",
                    breadcrumb: "reviews_generator",
                },
            },
            {
                path: "edit/:id",
                component: ReviewCreateComponent,
                name: "admin.review.edit",
                meta: {
                    isFrontend: false,
                    auth: true,
                    permissionUrl: "reviews",
                    breadcrumb: "edit",
                },
            },
            {
                path: "show/:id",
                component: ReviewShowComponent,
                name: "admin.review.show",
                meta: {
                    isFrontend: false,
                    auth: true,
                    permissionUrl: "review_show",
                    breadcrumb: "view",
                },
            },
        ],
    },
];
