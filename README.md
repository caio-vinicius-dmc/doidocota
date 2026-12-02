# DoidoCota

Sistema de cotas mensais em PHP e PDO com MariaDB ou MySQL. A interface usa CSS e JavaScript locais, incluindo no mural exibido na TV.

## Código-fonte consolidado

Esta pasta contém a aplicação completa, o esquema oficial em `database/schema.sql`, o exemplo de configuração e os scripts de provisionamento e testes. O esquema é completo e pode ser reimportado para atualizar instalações oficiais anteriores, preservando os dados. Não há uma sequência de migrações para executar.

Configuração privada (`app/config.local.php`), senhas de instalações, pacotes ZIP, backups e ambientes descartáveis de testes ficam fora do versionamento. As tabelas financeiras e as fotos ficam no banco de dados; o código-fonte não inclui uma cópia dos dados de trabalho. Os scripts de demonstração e de testes são ferramentas de desenvolvimento e não são executados automaticamente pela aplicação.

## XAMPP

Requer PHP 8.2 ou superior com PDO MySQL, mbstring e GD com suporte a JPEG, PNG e WebP. Inicie o Apache e o MariaDB no XAMPP. O ambiente local usa o banco `doidocota` em `127.0.0.1:3306` com o usuário `root` e senha vazia.

Se precisar recriar o banco local, execute no PowerShell:

```powershell
& C:/xampp/mysql/bin/mysql.exe -h 127.0.0.1 -u root -e 'CREATE DATABASE IF NOT EXISTS doidocota CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;'
& C:/xampp/mysql/bin/mysql.exe -h 127.0.0.1 -u root doidocota -e 'SOURCE C:/xampp/htdocs/awdoido-doidocota/database/schema.sql;'
```

- Abra o [mural público](http://localhost/awdoido-doidocota/).
- Digite o [endereço direto de administração](http://localhost/awdoido-doidocota/login.php). No primeiro acesso pelo próprio computador, crie seu usuário e sua senha.

Para preencher um banco local vazio com uma demonstração de compras de copa, execute:

```powershell
& C:/xampp/php/php.exe scripts/demo.php
```

A demonstração cria 9 participantes fictícios, seis competências e cinco fechamentos. O mês atual fica aberto para experimentar a cobrança e a consolidação. O comando para se encontrar registros financeiros ou participantes.

O mural destaca o carrossel de cotas em atraso e os totais da competência atual. Os cards de sobra e de falta para cobrir as despesas comparam apenas arrecadação e compras do mês. O card Total com saldo anterior soma o dinheiro arrecadado na competência ao saldo trazido do último fechamento anterior, antes de descontar as despesas atuais. O saldo anterior aparece discriminado dentro desse card e também no painel administrativo. Um déficit anterior mantém o sinal negativo e reduz o total. Ao expandir **Situação do grupo**, o carrossel diminui para dar espaço aos cards. Se a lista for longa, role dentro dela. Use **Tela cheia** para exibir em um monitor. A página consulta as atualizações a cada 60 segundos enquanto está visível. No modo automático, um cartão desliza para fora enquanto o próximo entra pelo lado oposto. Os botões 1s, 2s e 3s abaixo das fotos ajustam o intervalo entre pessoas e a velocidade da transição suave; o padrão ao abrir a página é 2s. A seleção permanece durante as atualizações automáticas do mural. Se o navegador estiver configurado para reduzir movimento, o carrossel começa pausado. Use **Reproduzir** para iniciar a troca animada.

## Cotas, compras e fechamento

1. No **Controle mensal**, selecione a competência e salve o valor da cota por pessoa. Um valor novo vale a partir do mês selecionado. Quando uma competência já tem pagamento, o valor usado fica registrado para preservar o histórico. Na mesma tela, salve uma data de vencimento dentro do mês escolhido. Essa data é exclusiva da competência e pode ser diferente em cada mês.
2. Marque cada participante como **Pago**, pendente ou **Isento**. Para entregas no lugar do dinheiro, clique em **Produtos**, informe os produtos e suas quantidades e confirme a contribuição. A pessoa fica como **Contribuiu**, com a cota integral cumprida naquele mês. Com o vencimento definido, o sistema classifica as pendências como **Em dia** até essa data e **Devendo** a partir do dia seguinte, no fuso de São Paulo. Competências sem vencimento definido continuam com os status manuais. Só **Pago** entra no arrecadado. **Isento** zera a cota da pessoa no mês selecionado.
3. Em **Despesas**, selecione o mês e registre os itens, o preço unitário e a quantidade inteira. O subtotal de cada compra é calculado em centavos. **Clonar mês anterior** copia os recorrentes com seus preços e quantidades. Você pode editar as cópias e acrescentar compras específicas daquele mês.
4. Clique em **Consolidar despesas** para confirmar o total das compras e bloquear sua edição. Volte ao **Controle mensal** para fechar a competência. Feche em ordem os meses com lançamentos. O saldo de caixa é o saldo anterior mais o arrecadado menos as compras. Sobras e déficits passam para a próxima competência.

O fechamento guarda os valores e status do mês. Para corrigir o último fechamento, use **Reabrir último fechamento**. Para editar as compras, reabra também a consolidação em **Despesas**. As competências com lançamentos da versão anterior mantêm o cálculo original até o fechamento ou a definição de uma cota fixa, quando permitida.

O card **Contribuições em produtos** mostra a quantidade de unidades e de pessoas que contribuíram na competência. Por exemplo, dois pacotes de café cumprem a cota após a confirmação do administrador e somam duas unidades entregues. No mural, clique na foto ou no nome da pessoa no grupo Contribuiu para expandir os produtos e quantidades entregues naquela competência. A consulta respeita a senha do mural, quando configurada, e também funciona pelo teclado. Os produtos não acrescentam dinheiro ao caixa nem geram despesas de compra. Os indicadores contam **Pago** e **Contribuiu** nas cotas cumpridas. Em meses abertos, é possível editar ou remover os itens; trocar para outro status remove a entrega após confirmação. O fechamento bloqueia essas alterações.

Em **Pessoas**, a desativação começa no mês atual por padrão. A pessoa deixa de aparecer nas listas principais, no controle e no mural a partir da competência escolhida. Pagamentos e entregas já registrados continuam compondo os totais históricos. Use a aba **Desativados** para consultar ou reativar cadastros. Meses anteriores à desativação preservam a participação.

O mesmo carrossel alterna lembretes amarelos para **Em dia** e alertas vermelhos para **Devendo**. Quem está **Pago**, **Contribuiu** ou **Isento** fica fora desses avisos. Ao passar o vencimento, os status e os indicadores da competência em aberto são atualizados conforme os acessos e a atualização automática do mural.

Em **Acesso**, o administrador pode proteger o mural com uma senha compartilhada. A opção começa em **Mural aberto**. Ao trocar a senha, visitantes precisam entrar novamente. Ao removê-la, o mural volta a abrir pelo link.

Em **Indicadores**, selecione uma competência para comparar arrecadação e despesas dos seis meses até ela, consultar o histórico do caixa e ver os status das cotas e os itens de maior gasto do mês. A taxa de cotas cumpridas considera pagamentos e contribuições em produtos, excluindo os isentos. Meses fechados usam os valores gravados no fechamento.

## Estrutura

```text
index.php              Mural público
login.php, sair.php    Autenticação e encerramento de sessão
controle.php           Painel mensal e atualização de status por Fetch
contribuicoes.php      Entregas de produtos e quantidades por pessoa e mês
indicadores.php        Gráficos e histórico financeiro por competência
pessoas.php            Cadastro, foto, arquivo e reativação
despesas.php           Gestão de despesas e clonagem
acesso.php             Controle da senha compartilhada do mural
photo.php              Fotos validadas e armazenadas no banco
app/                   Configuração, PDO, autenticação e regras do rateio
assets/                CSS, JavaScript e ícone
database/schema.sql    Tabelas e índices
scripts/               Provisionamento do administrador, demonstração local e testes HTTP
```

## Instalação pelo pacote da Hostinger

Use os arquivos da pasta `doidocota-final` para uma instalação nova. O ZIP contém o site, o `schema.sql` da distribuição contém o esquema completo e o administrador inicial, e o TXT contém a senha dessa conta.

1. No Gerenciador de Arquivos, envie `doidocota-hostinger-final.zip` para o `public_html` do domínio ou subdomínio escolhido e selecione **Extrair aqui**. O `index.php`, a pasta `assets/`, a pasta `app/` e os arquivos `.htaccess` já estão nas posições certas dentro do ZIP. [Extração pelo Gerenciador de Arquivos](https://www.hostinger.com/support/1583613-how-to-extract-archives-using-the-file-manager-in-hostinger/)
2. Crie um banco vazio com usuário e senha próprios. No phpMyAdmin, selecione esse banco e importe o `schema.sql` da pasta `doidocota-final`. [Importação pelo phpMyAdmin](https://www.hostinger.com/support/1884149-how-to-import-a-database-with-phpmyadmin-in-hostinger/)
3. No Gerenciador de Arquivos, abra o `app/config.local.php` que já veio no ZIP e preencha `db_name`, `db_user` e `db_password`. Se o painel informar outro servidor MySQL, preencha também `db_host`.

Abra o domínio por HTTPS para ver o mural. Entre pelo endereço direto `/login.php` com a conta indicada em `acesso-inicial.txt`. Guarde esse arquivo no computador e use o SQL apenas no phpMyAdmin.

O ambiente requer PHP 8.2 ou superior, PDO MySQL, mbstring e GD com WebP. Para aceitar fotos de até 5 MB, configure `upload_max_filesize` para pelo menos 5 MB e `post_max_size` para um valor maior. Antes de divulgar o mural, confira se `/controle.php` redireciona ao login sem sessão e se `/app/config.local.php` retorna **403**. [Configuração do PHP no hPanel](https://www.hostinger.com/support/4667515-how-to-manage-php-extensions-and-options-in-hostinger/)

Para atualizar uma instalação da versão oficial, importe primeiro o `schema.sql` completo da distribuição no banco atual. Ele cria as tabelas novas e mantém os registros e as contas existentes. Depois, extraia o `doidocota-atualizacao.zip` na pasta do site. Esse ZIP preserva o `app/config.local.php` já configurado.

## Instalação a partir do código-fonte

Os pacotes de distribuição e as senhas iniciais são entregues separadamente e não fazem parte do repositório. Para instalar diretamente deste código-fonte:

1. Importe `database/schema.sql` no banco escolhido. Esse arquivo contém apenas a estrutura e o estado inicial obrigatório, sem usuários administrativos ou dados de demonstração.
2. Para produção, copie `app/config.example.php` para `app/config.local.php`, preencha a conexão do banco e mantenha `environment` como `production`. No XAMPP, a configuração local padrão descrita acima dispensa esse arquivo.
3. Crie seu administrador executando `php scripts/create-admin.php seu_usuario`. O comando gera e exibe uma senha própria para a instalação. Sem SSH na hospedagem, execute localmente `php scripts/create-admin.php seu_usuario --sql` e aplique o `INSERT` gerado no banco de produção; a senha aparece no terminal.
4. Envie os arquivos PHP da raiz, `.htaccess`, `app/` e `assets/` para o diretório do site, preservando os arquivos `.htaccess` internos. `database/` e `scripts/` são usados para preparação e desenvolvimento; não precisam ficar no diretório público depois da instalação.
5. Acesse o mural pelo domínio HTTPS e o administrador diretamente em `/login.php`.

Para uma atualização, preserve `app/config.local.php` e o banco existente. Importe o esquema completo somente quando a versão trouxer alterações de estrutura. As últimas correções visuais do saldo anterior e da grade de situação do grupo não exigem alteração no banco.

## Repetir os testes HTTP

Crie um banco local descartável, importe o esquema nele e aponte temporariamente `app/config.local.php` para esse banco com `environment` local. Com Node.js 22 ou superior, execute:

```powershell
node scripts/test-http.mjs http://localhost/awdoido-doidocota/ --disposable-db
```

A suíte exige a tela de primeiro acesso, cria um administrador e dados fictícios, testa o bloqueio por tentativas e deixa os dados no banco descartável para inspeção no navegador. Ao terminar, restaure a configuração do banco de trabalho.
