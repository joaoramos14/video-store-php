# Instruções para agentes de código

## Projeto
7 Rent: locadora de filmes em Laravel 13 + Filament 5 + Livewire 4 + Tailwind 4, rodando no Docker. O site do cliente (catálogo, página do filme, "Meus aluguéis") é Blade; a área administrativa e as telas de login e cadastro são do Filament.

## Ambiente
- Os comandos do PHP rodam dentro do container: docker compose exec app php artisan ... / docker compose exec app composer ...
- O container app não tem Node; o Vite roda no container vite. Depois de mudar o vite.config.js: docker compose restart vite
- Arquivos criados por "php artisan make:*" ficam com dono root; avise o usuário para rodar: sudo chown -R $USER:$USER app bootstrap
- Não use "php artisan make:filament-theme" (ele roda npm no container app).

## Convenções
- Código, nomes de classes, métodos, rotas, URLs e nomes de testes em inglês.
- Textos de tela, mensagens, comentários e docblocks em português.
- Siga o estilo dos arquivos existentes; mudanças pequenas e focadas no que foi pedido.
- Não faça commit nem push: o usuário revisa e commita.
- Ao terminar, rode docker compose exec app php artisan test e mostre o resultado e o git diff (e o conteúdo de arquivos novos, que o git diff não mostra).

## Arquitetura
- Regras de negócio ficam em services (app/Services). Telas do Filament e controllers só chamam o service e mostram o resultado; exceções de domínio (RentalException, TmdbException) já trazem a mensagem para o usuário e viram Notification no Filament.
- Toda chamada ao TMDB passa pelo App\Services\TmdbClient (registrado como scoped no AppServiceProvider).
- Painéis: admin (/admin, só is_admin) e account (/account, login e cadastro). Quem entra em cada painel é decidido por User::canAccessPanel(), com match pelo ID do painel.
- A identidade visual dos painéis fica em App\Filament\SiteIdentity e em resources/css/filament/theme.css. Views próprias dentro do painel ficam em resources/views/filament.

## Armadilhas conhecidas
- Uma rota Blade com o mesmo método e URL de uma rota do Filament sobrescreve a do Filament sem aviso. Ao criar um resource, confira com php artisan route:list --path=admin.
- O painel account não tem páginas; a rota home em /account (authenticatedRoutes no AccountPanelProvider) evita um loop de redirecionamento. Não remova.
- Em testes, Http::fake precisa de * no padrão da URL, porque as chamadas ao TMDB têm query string.
- O once() memoriza por instância: só funciona porque o TmdbClient é scoped.
