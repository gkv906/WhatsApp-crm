{ pkgs, ... }: {
  # Which nixpkgs channel to use.
  channel = "stable-23.11"; # or "unstable"
  
  # Use https://search.nixos.org/packages to find packages
  packages = [
    pkgs.php82
    pkgs.php82Packages.composer
    pkgs.nodejs_20
    pkgs.mysql
    pkgs.zip
  ];
  
  # Sets environment variables in the workspace
  env = {};
  
  idx = {
    # Search for the extensions you want on https://open-vsx.org/ and use "publisher.id"
    extensions = [
      "bmewburn.vscode-intelephense-client"
      "Vue.volar"
    ];
    
    # Enable previews
    previews = {
      enable = true;
      previews = [
        {
          id = "laravel-backend";
          manager = "web";
          command = [
            "php"
            "artisan"
            "serve"
            "--port=$PORT"
            "--host=0.0.0.0"
          ];
          cwd = "laravel-backend";
        }
      ];
    };
  };
}