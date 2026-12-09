# DeterminApp API

## 1. Visao geral

- **Base URL local:** `/api/v1`
- **Formato:** JSON (`application/json`)
- **Autenticacao:** Laravel Sanctum com token bearer.
- **Cabecalho protegido:** `Authorization: Bearer <token>`
- **Cabecalho recomendado:** `Accept: application/json`
- **Timezone da aplicacao:** `America/Sao_Paulo` por configuracao padrao.

As respostas de recursos usam timestamps ISO 8601 em UTC, por exemplo
`2026-12-10T17:30:00.000000Z`. Datas civis como `due_date` e `ends_at` sao
strings `YYYY-MM-DD` e nao representam instantes.

O token retornado no cadastro/login e um token pessoal Sanctum. A configuracao
atual nao define expiracao automatica (`expiration = null`). Logout revoga o
token atual.

## 2. Respostas de erro

Todas as respostas de erro da API possuem `code`, `message` e `errors`.
Validacoes retornam HTTP `422` com estrutura semelhante a:

```json
{
  "code": "VALIDATION_ERROR",
  "message": "O título da atividade é obrigatório.",
  "errors": {
    "title": [
      "O título da atividade é obrigatório."
    ]
  }
}
```

Rotas protegidas sem autenticacao ou com token invalido retornam `401`.
Recursos de outro usuario normalmente resultam em `404`, pois a consulta e
feita pela relacao do usuario autenticado.

Algumas regras de negocio retornam `403`, `409` ou `422`, conforme indicado em
cada endpoint. O Flutter deve usar `code` para tratamento programatico e
`message` apenas para exibicao humana.

Codigos gerais implementados:

- `VALIDATION_ERROR` (`422`)
- `AUTHENTICATION_REQUIRED` (`401`)
- `INVALID_CREDENTIALS` (`401`)
- `RESOURCE_NOT_FOUND` (`404`)
- `INTERNAL_ERROR` (`500`)

Os codigos de regras de negocio estao descritos nas secoes correspondentes.

## 3. Autenticacao

### POST `/api/v1/register`

Autenticacao: nao requerida.

#### Corpo

| Campo | Obrigatorio | Regras |
|---|---:|---|
| `name` | sim | string, maximo 255 caracteres |
| `email` | sim | string, email valido, maximo 255, unico |
| `password` | sim | minimo 8 caracteres, letras e numeros |
| `password_confirmation` | sim | deve confirmar `password` |
| `timezone` | nao | string, timezone IANA valido |

Quando `timezone` e omitido, o banco usa `America/Sao_Paulo`. Quando informado,
o valor valido e persistido.

#### Sucesso: `201`

```json
{
  "message": "Usuário cadastrado com sucesso.",
  "data": {
    "user": {
      "id": 1,
      "name": "Ana",
      "email": "ana@example.com"
    },
    "token": "1|token-do-sanctum"
  }
}
```

O cadastro cria dez categorias de sistema para o usuario. O objeto `user` da
resposta nao inclui senha, `remember_token` nem `timezone`; o `timezone` nao e
exposto no objeto retornado por `register`/`login`, mesmo quando foi informado.
Consulte `GET /api/v1/user` para o perfil persistido.

Assim como no cadastro, o objeto `data.user` do login nao inclui o campo
`timezone`. O valor persistido pode ser consultado em `GET /api/v1/user`.

#### Erros

- `422`: campos obrigatorios ausentes, email invalido/duplicado, senha fraca,
  confirmacao incorreta ou timezone invalido.

### POST `/api/v1/login`

Autenticacao: nao requerida.

#### Corpo

```json
{
  "email": "ana@example.com",
  "password": "Senha12345"
}
```

Ambos os campos sao obrigatorios. `email` deve ter formato valido.

#### Sucesso: `200`

```json
{
  "message": "Login realizado com sucesso.",
  "data": {
    "user": {
      "id": 1,
      "name": "Ana",
      "email": "ana@example.com"
    },
    "token": "2|token-do-sanctum"
  }
}
```

#### Erros

- `401`: email inexistente ou senha incorreta. A mensagem e generica:
  `E-mail ou senha inválidos.`
- `422`: campos ausentes ou email com formato invalido.

### POST `/api/v1/logout`

Autenticacao: Sanctum obrigatoria.

Nao possui corpo.

#### Sucesso: `200`

```json
{
  "message": "Logout realizado com sucesso.",
  "data": null
}
```

O token atual e excluido. Token revogado nao deve ser reutilizado.

#### Erros

- `401`: visitante, token ausente ou invalido.

## 4. Usuario

### GET `/api/v1/user`

Autenticacao: Sanctum obrigatoria.

Nao possui query parameters nem corpo.

#### Sucesso: `200`

Retorna diretamente o model autenticado. Com os campos atuais, o formato
esperado e semelhante a:

```json
{
  "id": 1,
  "name": "Ana",
  "email": "ana@example.com",
  "email_verified_at": null,
  "timezone": "America/Sao_Paulo",
  "created_at": "2026-12-10T17:00:00.000000Z",
  "updated_at": "2026-12-10T17:00:00.000000Z"
}
```

`password` e `remember_token` sao ocultos pelo model. O endpoint nao usa um
API Resource dedicado, portanto sua serializacao esta acoplada ao model.

#### Erros

- `401`: nao autenticado.

### PATCH `/api/v1/user/timezone`

Autenticacao: Sanctum obrigatoria.

#### Corpo

```json
{
  "timezone": "Europe/Lisbon"
}
```

`timezone` e obrigatorio, deve ser string e deve ser reconhecido como timezone
IANA pelo Laravel/PHP. O endpoint altera somente o usuario autenticado.

#### Sucesso: `200`

```json
{
  "message": "Fuso horário atualizado com sucesso.",
  "data": {
    "timezone": "Europe/Lisbon"
  }
}
```

#### Erros

- `401`: nao autenticado.
- `422`: ausente, nulo, tipo invalido ou identificador inexistente.

## 5. Categorias

### GET `/api/v1/categories`

Autenticacao: Sanctum obrigatoria.

Nao possui query parameters. Retorna somente categorias do usuario autenticado,
ordenadas por `name`. Categorias soft-deleted nao aparecem; categorias inativas
continuam aparecendo e sao diferenciadas pelo campo `is_active: false`.

Os IDs sao gerados pelo banco e nao sao fixos. O Flutter deve sempre usar o
`id` retornado pela API, inclusive para as dez categorias de sistema criadas no
cadastro, sem presumir que uma categoria como `Estudos` tenha um ID especifico.

#### Sucesso: `200`

```json
{
  "data": [
    {
      "id": 42,
      "name": "Estudos",
      "is_system": true,
      "is_active": true,
      "created_at": "2026-12-10T17:00:00.000000Z",
      "updated_at": "2026-12-10T17:00:00.000000Z"
    }
  ]
}
```

### POST `/api/v1/categories`

Autenticacao: Sanctum obrigatoria.

#### Corpo

```json
{
  "name": "Projetos"
}
```

`name` e obrigatorio, string, maximo 100 caracteres e unico entre categorias
nao excluidas do mesmo usuario. `user_id`, `is_system` e `is_active` sao
proibidos no corpo.

#### Sucesso: `201`

```json
{
  "message": "Categoria criada com sucesso.",
  "data": {
    "id": 11,
    "name": "Projetos",
    "is_system": false,
    "is_active": true,
    "created_at": "2026-12-10T17:00:00.000000Z",
    "updated_at": "2026-12-10T17:00:00.000000Z"
  }
}
```

#### Erros

- `401`: nao autenticado.
- `422`: nome ausente, invalido, longo, duplicado ou campos internos enviados.

### PATCH `/api/v1/categories/{id}`

Autenticacao: Sanctum obrigatoria.

#### Parametro de rota

- `id`: identificador da categoria do usuario autenticado.

#### Corpo

```json
{
  "name": "Projetos pessoais"
}
```

`name` e obrigatorio, string, maximo 100 e unico entre categorias nao
excluidas do mesmo usuario. `user_id`, `is_system` e `is_active` sao proibidos.

Categorias de sistema nao podem ser renomeadas.

Erro (`403`):

```json
{
  "code": "CATEGORY_SYSTEM_PROTECTED",
  "message": "Categorias do sistema não podem ser renomeadas.",
  "errors": null
}
```

#### Sucesso: `200`

```json
{
  "message": "Categoria atualizada com sucesso.",
  "data": {
    "id": 11,
    "name": "Projetos pessoais",
    "is_system": false,
    "is_active": true,
    "created_at": "2026-12-10T17:00:00.000000Z",
    "updated_at": "2026-12-10T17:05:00.000000Z"
  }
}
```

#### Erros

- `401`: nao autenticado.
- `403`: categoria de sistema.
- `404`: categoria inexistente ou pertencente a outro usuario.
- `422`: validacao ou campos internos enviados.

### PATCH `/api/v1/categories/{id}/status`

Autenticacao: Sanctum obrigatoria.

#### Corpo

```json
{
  "is_active": false
}
```

Somente `is_active` e aceito e deve ser booleano. `name`, `user_id` e
`is_system` sao proibidos. Somente categorias de sistema podem ter o status
alterado.

#### Sucesso: `200`

```json
{
  "message": "Estado da categoria atualizado com sucesso.",
  "data": {
    "id": 1,
    "name": "Estudos",
    "is_system": true,
    "is_active": false,
    "created_at": "2026-12-10T17:00:00.000000Z",
    "updated_at": "2026-12-10T17:10:00.000000Z"
  }
}
```

#### Erros

- `401`: nao autenticado.
- `403`: categoria nao sistemica.
- `404`: categoria inexistente ou de outro usuario.
- `422`: `is_active` ausente/invalido ou campo proibido.

### DELETE `/api/v1/categories/{id}`

Autenticacao: Sanctum obrigatoria.

#### Parametro de rota

- `id`: categoria personalizada do usuario autenticado.

#### Corpo

```json
{
  "new_category_id": 42
}
```

`new_category_id` e obrigatorio, inteiro e deve identificar categoria ativa,
nao excluida e pertencente ao usuario autenticado.

A categoria de sistema nao pode ser excluida. Atividades `pending` e `active`
sao reclassificadas para a categoria de destino. Atividades com outro status
bloqueiam a exclusao para preservar o historico.

Erro por historico finalizado (`409`):

```json
{
  "code": "CATEGORY_HAS_FINISHED_ACTIVITIES",
  "message": "Não é possível excluir esta categoria porque existem atividades finalizadas vinculadas a ela.",
  "errors": null
}
```

#### Sucesso: `200`

```json
{
  "message": "Categoria excluída e atividades reclassificadas com sucesso."
}
```

#### Erros

- `401`: nao autenticado.
- `403`: categoria de sistema.
- `404`: categoria de origem ou destino nao encontrado no escopo do usuario.
- `409`: existem atividades finalizadas vinculadas.
- `422`: destino ausente, invalido, inativo, excluido, de outro usuario ou
  igual a categoria de origem.

## 6. Atividades

### GET `/api/v1/activities`

Autenticacao: Sanctum obrigatoria.

Nao possui query parameters. Retorna atividades do usuario autenticado em
ordem decrescente de `created_at`. Nao ha paginacao.

#### Sucesso: `200`

```json
{
  "data": [
    {
      "id": 10,
      "title": "Estudar PHP",
      "description": "Revisar transacoes",
      "category_id": 1,
      "type": "one_time",
      "priority": "high",
      "due_date": "2026-12-20",
      "status": "pending",
      "ends_at": null,
      "completed_at": null,
      "created_at": "2026-12-10T17:00:00.000000Z",
      "updated_at": "2026-12-10T17:00:00.000000Z"
    }
  ]
}
```

### POST `/api/v1/activities`

Autenticacao: Sanctum obrigatoria.

#### Corpo para `one_time`

```json
{
  "title": "Estudar PHP",
  "description": "Revisar transacoes",
  "category_id": 1,
  "type": "one_time",
  "priority": "high",
  "due_date": "2026-12-20"
}
```

#### Corpo para `fixed`

```json
{
  "title": "Exercicio",
  "category_id": 1,
  "type": "fixed"
}
```

Campos:

- `title`: obrigatorio, string, maximo 150.
- `description`: opcional, nullable, string.
- `category_id`: obrigatorio, inteiro, categoria ativa e nao excluida do
  usuario.
- `type`: obrigatorio, `one_time` ou `fixed`.
- `priority`: obrigatoria para `one_time`; proibida para `fixed`; valores
  `low`, `medium`, `high`.
- `due_date`: obrigatoria para `one_time`; proibida para `fixed`; formato
  `YYYY-MM-DD`; entre hoje e hoje + 29 dias no fuso do usuario.
- `status`, `completed_at`, `ends_at` e `user_id`: proibidos.

Atividades `one_time` iniciam `pending`. Atividades `fixed` iniciam `active`,
sem prioridade ou `due_date`, e recebem `ends_at` no ultimo dia do mes local do
usuario.

#### Sucesso: `201`

Retorna o mesmo formato do Resource de atividade:

```json
{
  "message": "Atividade criada com sucesso.",
  "data": {
    "id": 10,
    "title": "Estudar PHP",
    "description": "Revisar transacoes",
    "category_id": 1,
    "type": "one_time",
    "priority": "high",
    "due_date": "2026-12-20",
    "status": "pending",
    "ends_at": null,
    "completed_at": null,
    "created_at": "2026-12-10T17:00:00.000000Z",
    "updated_at": "2026-12-10T17:00:00.000000Z"
  }
}
```

#### Erros

- `401`: nao autenticado.
- `422`: campos ausentes, tipo/prioridade invalidos, categoria invalida,
  prazo fora do limite ou campos controlados enviados.

### GET `/api/v1/activities/{id}`

Autenticacao: Sanctum obrigatoria.

Retorna uma atividade do usuario autenticado no formato `ActivityResource`.

#### Erros

- `401`: nao autenticado.
- `404`: atividade inexistente ou pertencente a outro usuario.

### PATCH `/api/v1/activities/{id}`

Autenticacao: Sanctum obrigatoria.

#### Corpo

```json
{
  "description": "Descricao atualizada",
  "category_id": 2
}
```

Campos aceitos:

- `description`: opcional, nullable, string.
- `category_id`: opcional, mas quando presente e obrigatorio, inteiro e deve
  ser categoria ativa, nao excluida e do mesmo usuario.

`title`, `type`, `priority`, `due_date`, `status`, `completed_at`, `ends_at` e
`user_id` sao proibidos.

A troca de categoria e permitida apenas para:

- atividade `one_time` com status `pending`;
- atividade `fixed` com status `active`.

#### Sucesso: `200`

```json
{
  "message": "Atividade atualizada com sucesso.",
  "data": {
    "id": 10,
    "title": "Estudar PHP",
    "description": "Descricao atualizada",
    "category_id": 2,
    "type": "one_time",
    "priority": "high",
    "due_date": "2026-12-20",
    "status": "pending",
    "ends_at": null,
    "completed_at": null,
    "created_at": "2026-12-10T17:00:00.000000Z",
    "updated_at": "2026-12-10T17:10:00.000000Z"
  }
}
```

#### Erros

- `401`: nao autenticado.
- `403`: troca de categoria proibida pelo tipo/status.
- `404`: atividade ou categoria fora do escopo.
- `422`: campos proibidos ou dados invalidos.

### PATCH `/api/v1/activities/{id}/complete`

Autenticacao: Sanctum obrigatoria.

Nao possui corpo. Somente atividades `one_time` `pending` podem ser concluídas.

A operacao altera o status para `completed`, preenche `completed_at` em UTC e
cria uma execucao automaticamente dentro da mesma transacao.

#### Sucesso: `200`

```json
{
  "message": "Atividade concluída com sucesso.",
  "data": {
    "id": 10,
    "title": "Estudar PHP",
    "description": null,
    "category_id": 1,
    "type": "one_time",
    "priority": "high",
    "due_date": "2026-12-20",
    "status": "completed",
    "ends_at": null,
    "completed_at": "2026-12-10T17:30:00.000000Z",
    "created_at": "2026-12-10T17:00:00.000000Z",
    "updated_at": "2026-12-10T17:30:00.000000Z"
  }
}
```

#### Erros

- `401`: nao autenticado.
- `404`: atividade inexistente ou de outro usuario.
- `422`: atividade fixa, pontual ja concluida ou outro status diferente de
  `pending`.

## 7. Execucoes

### GET `/api/v1/activities/{id}/executions`

Autenticacao: Sanctum obrigatoria.

Retorna somente execucoes nao excluidas da atividade do usuario, ordenadas por
`executed_at` decrescente. Nao ha paginacao.

#### Sucesso: `200`

```json
{
  "data": [
    {
      "id": 20,
      "executed_at": "2026-12-10T17:30:00.000000Z",
      "created_at": "2026-12-10T17:31:00.000000Z"
    }
  ]
}
```

### POST `/api/v1/activities/{id}/executions`

Autenticacao: Sanctum obrigatoria.

#### Corpo

```json
{
  "executed_at": "2026-12-10T14:30:00.123456-03:00"
}
```

`executed_at` e obrigatorio, deve ser string ISO 8601 com timezone explicito:

- `Z`, por exemplo `2026-12-10T17:30:00Z`;
- offset, por exemplo `2026-12-10T14:30:00-03:00`;
- fracoes de segundo sao aceitas.

Datas sem offset, como `2026-12-10T14:30:00`, sao rejeitadas. Datas futuras
sao rejeitadas. `activity_id`, `user_id`, `created_at`, `updated_at` e
`deleted_at` sao proibidos.

Somente atividades `fixed` com status `active` aceitam esta rota. O instante e
normalizado para UTC. A data civil usada para validar o periodo e calculada no
timezone do usuario. A data deve ficar entre a data local de criacao da
atividade e `ends_at`, inclusive.

#### Sucesso: `201`

```json
{
  "message": "Execução registrada com sucesso.",
  "data": {
    "id": 20,
    "executed_at": "2026-12-10T17:30:00.123456Z",
    "created_at": "2026-12-10T17:31:00.000000Z"
  }
}
```

#### Erros

- `401`: nao autenticado.
- `404`: atividade inexistente ou de outro usuario.
- `422`: formato invalido, data futura, atividade nao fixa/ativa ou data fora
  do periodo de validade.

### DELETE `/api/v1/activities/{id}/executions/{executionId}`

Autenticacao: Sanctum obrigatoria.

Exclui logicamente uma execucao pertencente a atividade do usuario. A
atividade deve ser `fixed` e `active`. O limite e de tres exclusoes por usuario
por mes civil, compartilhado entre todas as atividades. O mes e calculado no
timezone do usuario e a contagem usa o instante de `deleted_at`.

#### Sucesso: `200`

```json
{
  "message": "Execução excluída com sucesso.",
  "limit": 3,
  "used": 1,
  "remaining": 2
}
```

#### Limite atingido: `422`

```json
{
  "code": "EXECUTION_MONTHLY_LIMIT_REACHED",
  "message": "Você atingiu o limite de 3 exclusões neste mês.",
  "errors": null,
  "limit": 3,
  "used": 3,
  "remaining": 0
}
```

#### Erros

- `401`: nao autenticado.
- `404`: atividade/execucao inexistente, de outro usuario ou execucao ja
  excluida.
- `422`: atividade nao fixa/ativa ou limite mensal atingido.

## 8. Enums e estados

### Tipo

- `one_time`
- `fixed`

### Status

- `pending`
- `completed`
- `lost`
- `active`
- `ended`

### Prioridade

- `low`
- `medium`
- `high`

## 9. Transicoes realmente expostas

A API atual permite:

- criar `one_time` como `pending`;
- criar `fixed` como `active`;
- concluir `one_time` `pending` para `completed`;
- alterar descricao;
- alterar categoria somente nos estados permitidos;
- alterar status de categorias de sistema;
- encerrar logicamente execucoes de atividades fixas ativas.

Embora `lost` e `ended` existam no enum, nao existe endpoint publico para
alterar arbitrariamente o status da atividade. Tambem nao existem endpoints de
restauracao, novas tentativas ou exclusao de atividades.

## 10. Politica de datas

### Instantes

Use ISO 8601 com `Z` ou offset:

```text
2026-12-10T14:30:00-03:00
2026-12-10T17:30:00Z
```

`executed_at`, `completed_at`, `created_at` e `updated_at` representam
instantes. Respostas de recursos os serializam em UTC.

### Datas civis

Use somente:

```text
2026-12-20
```

`due_date` e `ends_at` nao devem receber horario nem offset.

### Fuso do usuario

Cada usuario possui seu timezone IANA. O timezone influencia:

- o dia atual usado na validacao de `due_date`;
- o ultimo dia do mes de uma atividade `fixed`;
- a conversao do instante de uma execucao para verificar a validade civil;
- o mes civil usado no limite de exclusoes.

## 11. Divergencias e lacunas

- Nao existe documentacao OpenAPI no repositorio.
- O README atual e o template padrao do Laravel e nao documenta a API.
- Nao ha paginacao em nenhuma listagem.
- Nao ha filtros nem parametros de ordenacao configuraveis.
- O endpoint `/user` retorna o model diretamente, sem Resource dedicado.
- Mensagens de erro nao possuem codigos estaveis para consumo programatico.
- Nao existem endpoints para alterar `lost`/`ended`, restaurar execucoes,
  excluir atividades ou criar novas tentativas.
- A suite de concorrencia deve ser executada isoladamente do restante da suite
  MySQL, pois usa o mesmo banco e os testes normais usam `RefreshDatabase`.

## 12. Validacao desta documentacao

O contrato acima foi conferido contra:

- `routes/api.php`;
- Controllers em `app/Http/Controllers/Api/V1`;
- Form Requests em `app/Http/Requests`;
- Resources em `app/Http/Resources`;
- Models, Enums e migrations;
- testes Feature e Unit existentes.

Esta documentacao representa o comportamento atual observado no backend. Ela nao
descreve funcionalidades apenas planejadas ou mencionadas em especificacoes
anteriores.
