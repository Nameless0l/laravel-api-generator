import { withMermaid } from "vitepress-plugin-mermaid";
import llmstxt from "vitepress-plugin-llms";

const enCliSidebar = [
  {
    text: "Introduction",
    items: [
      { text: "Getting Started", link: "/guide/getting-started" },
      { text: "Compared to API Platform", link: "/guide/comparison" },
    ],
  },
  {
    text: "Generate",
    items: [
      { text: "The make:fullapi Command", link: "/guide/generating" },
      { text: "Field Types & Primary Keys", link: "/guide/field-types" },
      { text: "Relationships", link: "/guide/relationships" },
    ],
  },
  {
    text: "Sources",
    items: [
      { text: "YAML & JSON Schemas", link: "/guide/schema-files" },
      { text: "Mermaid Diagrams", link: "/guide/mermaid" },
      { text: "OpenAPI Specs", link: "/guide/openapi" },
      { text: "From an Existing Database", link: "/guide/from-database" },
    ],
  },
  {
    text: "Day 30",
    items: [
      { text: "Evolving Entities", link: "/guide/evolving" },
      { text: "Generated Tests", link: "/guide/testing" },
      { text: "API Docs & Postman", link: "/guide/docs-and-postman" },
      { text: "MCP Tools for Your API", link: "/guide/mcp-tools" },
    ],
  },
  {
    text: "Advanced",
    items: [
      { text: "Customizing Stubs", link: "/guide/customizing-stubs" },
      { text: "Tools & Agents", link: "/guide/integrations" },
      { text: "MCP Server", link: "/guide/mcp" },
    ],
  },
  {
    text: "Reference",
    items: [
      { text: "CLI Reference", link: "/reference/cli" },
      { text: "Upgrading to 4.0", link: "/guide/upgrading" },
      { text: "Changelog", link: "/changelog" },
      { text: "Package Architecture", link: "/architecture.html", target: "_self" },
    ],
  },
];

const enExtensionSidebar = [
  {
    text: "Getting Started",
    items: [{ text: "Overview & Install", link: "/guide/extension/" }],
  },
  {
    text: "Generate",
    items: [
      { text: "Entity Builder", link: "/guide/extension/builder" },
      { text: "Sources & Review", link: "/guide/extension/imports" },
    ],
  },
  {
    text: "Explore",
    items: [
      {
        text: "Diagram & Sidebar",
        link: "/guide/extension/diagram-and-sidebar",
      },
      {
        text: "API Ready & Project Actions",
        link: "/guide/extension/quick-actions",
      },
    ],
  },
  {
    text: "Reference",
    items: [
      { text: "Commands & Settings", link: "/guide/extension/reference" },
      { text: "Troubleshooting", link: "/guide/extension/troubleshooting" },
    ],
  },
];

const frCliSidebar = [
  {
    text: "Introduction",
    items: [
      { text: "Démarrage rapide", link: "/fr/guide/getting-started" },
      { text: "Comparaison avec API Platform", link: "/fr/guide/comparison" },
    ],
  },
  {
    text: "Générer",
    items: [
      { text: "La commande make:fullapi", link: "/fr/guide/generating" },
      {
        text: "Types de champs & clés primaires",
        link: "/fr/guide/field-types",
      },
      { text: "Relations", link: "/fr/guide/relationships" },
    ],
  },
  {
    text: "Sources",
    items: [
      { text: "Schémas YAML & JSON", link: "/fr/guide/schema-files" },
      { text: "Diagrammes Mermaid", link: "/fr/guide/mermaid" },
      { text: "Specs OpenAPI", link: "/fr/guide/openapi" },
      { text: "Depuis une base existante", link: "/fr/guide/from-database" },
    ],
  },
  {
    text: "Jour 30",
    items: [
      { text: "Faire évoluer les entités", link: "/fr/guide/evolving" },
      { text: "Tests générés", link: "/fr/guide/testing" },
      { text: "Doc API & Postman", link: "/fr/guide/docs-and-postman" },
      { text: "Outils MCP pour votre API", link: "/fr/guide/mcp-tools" },
    ],
  },
  {
    text: "Avancé",
    items: [
      { text: "Personnaliser les stubs", link: "/fr/guide/customizing-stubs" },
      { text: "Outils et agents", link: "/fr/guide/integrations" },
      { text: "Serveur MCP", link: "/fr/guide/mcp" },
    ],
  },
  {
    text: "Référence",
    items: [
      { text: "Référence CLI", link: "/fr/reference/cli" },
      { text: "Passer à la 4.0", link: "/fr/guide/upgrading" },
      { text: "Changelog", link: "/fr/changelog" },
      { text: "Architecture du package", link: "/architecture.html", target: "_self" },
    ],
  },
];

const frExtensionSidebar = [
  {
    text: "Démarrage",
    items: [
      { text: "Découverte & installation", link: "/fr/guide/extension/" },
    ],
  },
  {
    text: "Générer",
    items: [
      { text: "Builder d'entités", link: "/fr/guide/extension/builder" },
      {
        text: "Sources & relecture",
        link: "/fr/guide/extension/imports",
      },
    ],
  },
  {
    text: "Explorer",
    items: [
      {
        text: "Diagramme & sidebar",
        link: "/fr/guide/extension/diagram-and-sidebar",
      },
      {
        text: "API prête & actions du projet",
        link: "/fr/guide/extension/quick-actions",
      },
    ],
  },
  {
    text: "Référence",
    items: [
      { text: "Commandes & réglages", link: "/fr/guide/extension/reference" },
      { text: "Dépannage", link: "/fr/guide/extension/troubleshooting" },
    ],
  },
];

export default withMermaid({
  title: "Laravel API Generator",
  base: "/laravel-api-generator/",
  lastUpdated: true,
  sitemap: {
    hostname: "https://nameless0l.github.io/laravel-api-generator/",
  },
  vite: {
    // The French pages duplicate the English ones; one language is enough for LLMs.
    plugins: [llmstxt({ ignoreFiles: ["fr/**"] })],
  },
  head: [
    [
      "link",
      {
        rel: "icon",
        type: "image/png",
        href: "/laravel-api-generator/favicon.png",
      },
    ],
    ["meta", { property: "og:title", content: "Laravel API Generator" }],
    [
      "meta",
      {
        property: "og:description",
        content:
          "One command. Your whole Laravel API: tests written, docs included, zero lock-in.",
      },
    ],
  ],
  locales: {
    root: {
      label: "English",
      lang: "en-US",
      description:
        "One command. Your whole Laravel API: models, services, DTOs, policies, written tests and docs, with zero lock-in.",
      themeConfig: {
        nav: [
          { text: "Guide", link: "/guide/getting-started" },
          { text: "CLI Reference", link: "/reference/cli" },
          { text: "VS Code Extension", link: "/guide/extension/" },
          { text: "Changelog", link: "/changelog" },
          {
            text: "Issues",
            link: "https://github.com/Nameless0l/laravel-api-generator/issues",
          },
        ],
        sidebar: {
          "/guide/extension/": enExtensionSidebar,
          "/": enCliSidebar,
        },
        editLink: {
          pattern:
            "https://github.com/Nameless0l/laravel-api-generator/edit/main/docs/:path",
          text: "Edit this page on GitHub",
        },
        footer: {
          message:
            'Released under the MIT License. Free forever: <a href="https://github.com/sponsors/Nameless0l" target="_blank" rel="noopener">sponsor the project ❤</a>',
          copyright: "© Mbassi Loïc Aron (Nameless0l)",
        },
      },
    },
    fr: {
      label: "Français",
      lang: "fr-FR",
      link: "/fr/",
      description:
        "Une commande. Toute votre API Laravel : modèles, services, DTO, policies, tests écrits et documentation, sans lock-in.",
      themeConfig: {
        nav: [
          { text: "Guide", link: "/fr/guide/getting-started" },
          { text: "Référence CLI", link: "/fr/reference/cli" },
          { text: "Extension VS Code", link: "/fr/guide/extension/" },
          { text: "Changelog", link: "/fr/changelog" },
          {
            text: "Issues",
            link: "https://github.com/Nameless0l/laravel-api-generator/issues",
          },
        ],
        sidebar: {
          "/fr/guide/extension/": frExtensionSidebar,
          "/fr/": frCliSidebar,
        },
        outline: { label: "Sur cette page" },
        docFooter: { prev: "Page précédente", next: "Page suivante" },
        lastUpdated: { text: "Mis à jour le" },
        returnToTopLabel: "Retour en haut",
        darkModeSwitchLabel: "Apparence",
        sidebarMenuLabel: "Menu",
        langMenuLabel: "Changer de langue",
        editLink: {
          pattern:
            "https://github.com/Nameless0l/laravel-api-generator/edit/main/docs/:path",
          text: "Modifier cette page sur GitHub",
        },
        footer: {
          message:
            'Publié sous licence MIT. Gratuit pour toujours : <a href="https://github.com/sponsors/Nameless0l" target="_blank" rel="noopener">soutenir le projet ❤</a>',
          copyright: "© Mbassi Loïc Aron (Nameless0l)",
        },
      },
    },
  },
  themeConfig: {
    logo: "/logo.png",
    socialLinks: [
      {
        icon: "github",
        link: "https://github.com/Nameless0l/laravel-api-generator",
      },
    ],
    search: {
      provider: "local",
      options: {
        locales: {
          fr: {
            translations: {
              button: {
                buttonText: "Rechercher",
                buttonAriaLabel: "Rechercher",
              },
              modal: {
                displayDetails: "Afficher la liste détaillée",
                resetButtonTitle: "Effacer la recherche",
                backButtonTitle: "Fermer la recherche",
                noResultsText: "Aucun résultat pour",
                footer: {
                  selectText: "pour sélectionner",
                  navigateText: "pour naviguer",
                  closeText: "pour fermer",
                },
              },
            },
          },
        },
      },
    },
  },
});
