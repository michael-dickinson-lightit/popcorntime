<?php

// ─── NAMESPACE ────────────────────────────────────────────────────────────────
// La "dirección postal" de esta clase dentro del proyecto.
// "Moviepedia" viene del composer.json donde declaramos que "Moviepedia\" apunta a "src/".
// "Commands" coincide con la carpeta src/Commands/ donde vive este archivo.
// Por eso en moviepedia escribimos: use Moviepedia\Commands\ShowCommand;
// Sin namespace, si Symfony o Guzzle tuvieran una clase llamada "ShowCommand",
// PHP no sabría cuál de las dos usar. El namespace las hace inequívocamente distintas.
namespace Moviepedia\Commands;

// ─── IMPORTS ─────────────────────────────────────────────────────────────────
use GuzzleHttp\Client;                              // Cliente HTTP para hacer requests a OMDB
use Symfony\Component\Console\Command\Command;       // Clase base que todo comando debe extender
use Symfony\Component\Console\Input\InputArgument;   // Para definir argumentos (ej: el nombre de la peli)
use Symfony\Component\Console\Input\InputInterface;  // Representa lo que el usuario escribió
use Symfony\Component\Console\Input\InputOption;     // Para definir opciones (ej: --fullPlot)
use Symfony\Component\Console\Output\OutputInterface;// Representa la pantalla donde se escribe
use Symfony\Component\Console\Helper\Table;          // Para mostrar datos en formato tabla

// ─── LA CLASE ─────────────────────────────────────────────────────────────────
// "extends Command" significa que ShowCommand hereda todo el comportamiento de
// la clase Command de Symfony. Command sabe cómo integrarse con la Application,
// manejar --help, validar argumentos, etc. Nosotros solo completamos los huecos.
class ShowCommand extends Command
{
    // ─── configure() ─────────────────────────────────────────────────────────
    // Este método se llama automáticamente cuando la Application registra el
    // comando. Acá le decís a Symfony Console cómo se llama tu comando, qué
    // argumentos acepta y qué opciones tiene.
    protected function configure(): void
    {
        $this
            // El nombre que el usuario escribe en la terminal: ./moviepedia show
            ->setName('show')

            // Descripción corta que aparece en ./moviepedia --help
            ->setDescription('Shows information about a movie')

            // Argumento: es obligatorio y va después del nombre del comando.
            // Ej: ./moviepedia show scarface  → 'scarface' es el argumento 'movie'
            // InputArgument::REQUIRED significa que si el usuario no lo pone, da error.
            ->addArgument('movie', InputArgument::REQUIRED, 'The name of the movie')

            // Opción: es opcional y empieza con --
            // Ej: ./moviepedia show scarface --fullPlot
            // InputOption::VALUE_NONE significa que es un "flag": está o no está, no tiene valor.
            ->addOption('fullPlot', null, InputOption::VALUE_NONE, 'Display the full plot of the movie');
    }

    // ─── execute() ────────────────────────────────────────────────────────────
    // Este es el corazón del comando. Symfony Console lo llama cuando el usuario
    // ejecuta "show". Recibe dos objetos:
    //   $input  → todo lo que el usuario escribió (argumentos y opciones)
    //   $output → la "pantalla", usás $output->writeln() para imprimir
    //
    // Debe retornar un código de salida:
    //   Command::SUCCESS (= 0) → todo salió bien
    //   Command::FAILURE (= 1) → algo falló
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // ── Leer el argumento 'movie' ─────────────────────────────────────────
        // getArgument() devuelve el string que el usuario escribió.
        // Si corrió: ./moviepedia show "the godfather"  →  $movieName = "the godfather"
        $movieName = $input->getArgument('movie');

        // ── Leer la opción --fullPlot ─────────────────────────────────────────
        // getOption() devuelve true si el usuario puso --fullPlot, false si no.
        $showFullPlot = $input->getOption('fullPlot');

        // ── Leer la API key del .env ──────────────────────────────────────────
        // getenv() lee variables de entorno. El docker-compose.yml pasa las
        // variables del .env al contenedor, así que dentro de Docker esta
        // función puede leer OMDB_API_KEY.
        $apiKey = $_ENV['OMDB_API_KEY'] ?? getenv('OMDB_API_KEY');

        // ── Crear el cliente HTTP (Guzzle) ────────────────────────────────────
        // GuzzleHttp\Client es la clase que hace requests HTTP (como un browser
        // pero desde código). Le pasamos la URL base de OMDB, así en cada
        // request solo tenemos que especificar los parámetros.
        $client = new Client([
            'base_uri' => 'https://www.omdbapi.com/',
        ]);

        // ── Hacer el request a OMDB ───────────────────────────────────────────
        // $client->get() hace un GET request. El segundo parámetro es un array
        // de opciones; 'query' son los parámetros que van en la URL:
        //   ?t=scarface&apikey=xxx&plot=short
        // 'plot' puede ser 'short' o 'full' según si el usuario pasó --fullPlot
        $response = $client->get('/', [
            'query' => [
                't'      => $movieName,
                'apikey' => $apiKey,
                'plot'   => $showFullPlot ? 'full' : 'short',
            ],
        ]);

        // ── Decodificar la respuesta JSON ─────────────────────────────────────
        // OMDB responde con JSON (texto plano con formato). getBody() obtiene
        // el cuerpo de la respuesta, y json_decode lo convierte a un array de
        // PHP que podemos usar normalmente.
        // El segundo parámetro 'true' hace que sea un array asociativo
        // (accedés con $data['Title']) en vez de un objeto ($data->Title).
        $data = json_decode($response->getBody(), true);

        // ── Verificar si OMDB encontró la película ────────────────────────────
        // Si no encuentra nada, OMDB devuelve {"Response":"False","Error":"Movie not found!"}
        if ($data['Response'] === 'False') {
            $output->writeln("<error>Movie not found: {$movieName}</error>");
            return Command::FAILURE;
        }

        // ── Mostrar los datos en una tabla ────────────────────────────────────
        // Table es una clase de Symfony Console que formatea datos en filas y
        // columnas con bordes, como una tabla de base de datos en la terminal.
        $table = new Table($output);

        // setHeaders define la primera fila (el encabezado de cada columna)
        $table->setHeaders(['Field', 'Value']);

        // setRows define las filas de datos. Cada fila es un array con dos
        // elementos: el nombre del campo y su valor del JSON de OMDB.
        $table->setRows([
            ['Title',       $data['Title']],
            ['Year',        $data['Year']],
            ['Rated',       $data['Rated']],
            ['Released',    $data['Released']],
            ['Runtime',     $data['Runtime']],
            ['Genre',       $data['Genre']],
            ['Director',    $data['Director']],
            ['Writer',      $data['Writer']],
            ['Actors',      $data['Actors']],
            ['Plot',        wordwrap($data['Plot'], 80, "\n", true)],
            ['Language',    $data['Language']],
            ['Country',     $data['Country']],
            ['Awards',      $data['Awards']],
            ['Poster',      $data['Poster']],
            ['Metascore',   $data['Metascore']],
            ['IMDB Rating', $data['imdbRating']],
            ['IMDB Votes',  $data['imdbVotes']],
            ['IMDB ID',     $data['imdbID']],
            ['Type',        $data['Type']],
            ['DVD',         $data['DVD']],
            ['Box Office',  $data['BoxOffice']],
            ['Production',  $data['Production']],
            ['Website',     $data['Website']],
        ]);

        // render() imprime la tabla en la terminal
        $table->render();

        return Command::SUCCESS;
    }
}
