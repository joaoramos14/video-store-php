# 7 Rent — locadora de filmes

Sistema de locadora desenvolvido com Laravel 13, Filament 5, Livewire 4 e MySQL. O cliente reserva filmes pelo site, retira na loja e devolve no balcão. O cadastro de filmes e gêneros conta com integração à API do [TMDB](https://www.themoviedb.org/).

> Projeto de treinamento para praticar Laravel, Docker e integração com APIs.

## Como funciona o aluguel

1. **Reserva (site):** o cliente escolhe o filme e o período do aluguel. A reserva já separa uma cópia do estoque.
2. **Retirada (balcão):** o administrador confirma a retirada. O prazo de devolução começa a contar a partir desse momento.
3. **Devolução (balcão):** o administrador registra a devolução e a cópia volta a ficar disponível no estoque.

O cliente pode cancelar a reserva antes da retirada. Caso ninguém retire o filme dentro do prazo, a retirada passa a ser recusada e a tarefa agendada (serviço `scheduler`, a cada 5 minutos) marca a reserva como expirada. O prazo padrão é de 24 horas e pode ser configurado pela variável `RENTAL_RESERVATION_HOURS`. Nos dois casos, a cópia retorna ao estoque.

**Multa por atraso:** cada dia ou fração de dia de atraso custa 1,5 vez o valor da diária do aluguel.

O cliente só pode avaliar filmes que já retirou e pode registrar uma avaliação por aluguel.

## Acesso e funcionalidades

O site do cliente inclui o catálogo, a página de cada filme e a área **Meus aluguéis**. É necessário entrar para acessar as páginas do catálogo e dos aluguéis. Visitantes que tentam acessar uma página protegida são levados ao login.

Clientes criam uma conta em `/account/register` e entram em `/account/login`. As telas de autenticação são fornecidas pelo Filament.

O painel administrativo fica em `/admin` e só pode ser acessado por usuários com `is_admin` habilitado. Ele oferece:

- **Gêneros:** cadastro com sugestões do TMDB.
- **Filmes:** busca no TMDB que preenche os dados do formulário e permite cadastrar o gênero principal que ainda não exista.
- **Aluguéis:** acompanhamento em abas por situação, confirmação de retirada e registro de devolução.

Usuários administradores veem o link **Painel admin** no topo do site.

## Requisitos

- Docker
- Docker Compose
- Chave de API do TMDB para habilitar as sugestões de filmes e gêneros

## Como executar o projeto

Clone o repositório e acesse a pasta do projeto. Em seguida, crie o arquivo de ambiente:

```bash
cp .env.example .env
```

Abra o arquivo `.env` e preencha `DB_PASSWORD` (senha do usuário da aplicação no MySQL) e `DB_ROOT_PASSWORD` (senha do `root`). Use valores diferentes. O Docker Compose não sobe se uma das duas estiver vazia.

Se estiver reutilizando um volume de banco já inicializado, mantenha as credenciais consistentes com as que foram configuradas anteriormente. Alterar as variáveis no `.env` não altera automaticamente as senhas de um banco existente.

Para habilitar as sugestões de filmes e gêneros, configure também `TMDB_API_KEY` com sua chave de API do TMDB. Essa chave é opcional para iniciar a aplicação, mas necessária para utilizar a integração.

Inicie os serviços:

```bash
docker compose up -d --build
```

Na primeira execução, aguarde a instalação das dependências do Composer no container `app`. Para acompanhar os logs:

```bash
docker compose logs -f app
```

Quando a aplicação estiver pronta, gere a chave do Laravel e execute as migrations com os dados iniciais:

```bash
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
```

Acesse [http://localhost:8000](http://localhost:8000). O Vite roda no container `vite` e serve os assets durante o desenvolvimento.

O seed cria duas contas de exemplo:

| Perfil  | E-mail                | Senha  |
|---------|-----------------------|--------|
| Admin   | admin@locadora.test   | 123456 |
| Cliente | cliente@locadora.test | 123456 |

Essas contas servem apenas para desenvolvimento. Troque as senhas antes de publicar o sistema em qualquer lugar.

## Serviços do Docker

| Serviço     | Para que serve                                                      | Porta                |
|-------------|---------------------------------------------------------------------|----------------------|
| `app`       | Laravel (`php artisan serve`)                                       | 8000                 |
| `scheduler` | Tarefas agendadas: expira reservas (a cada 5 min)                   | —                    |
| `vite`      | Assets do front-end                                                 | 5173                 |
| `db`        | MySQL 8                                                             | 3306 (só localhost)  |

## TMDB

Crie uma chave gratuita em https://www.themoviedb.org/settings/api e coloque no `.env`:

```
TMDB_API_KEY=sua-chave
```

O painel de gêneros permite escolher sugestões retornadas pelo TMDB. Ao buscar um filme para cadastrar, os dados do formulário são preenchidos pela API e, se o gênero principal ainda não existir, ele pode ser cadastrado durante o processo.

Se o certificado da rede bloquear a conexão SSL, use `TMDB_VERIFY_SSL=false`, apenas em desenvolvimento.

## Tema do painel

O tema compartilhado dos painéis Filament fica em `resources/css/filament/theme.css` e é compilado pelo Vite junto com os assets do site. Se alterar `vite.config.js`, reinicie o Vite:

```bash
docker compose restart vite
```

Em produção, `npm run build` inclui o tema junto com os demais assets configurados no Vite.

## Testes

```bash
docker compose exec app php artisan test
```

Os testes usam SQLite em memória e não alteram o banco do Docker.
