{ pkgs, ... }: {
  channel = "stable-23.11";
  
  packages = [
    pkgs.php82
    pkgs.php82Packages.composer
    pkgs.nodejs_20
    pkgs.zip
  ];
  
  env = {};
  
  idx = {
    extensions = [
      "bmewburn.vscode-intelephense-client"
      "Vue.volar"
    ];
    
    previews = {
      enable = true;
      previews = {
        web = {
          command = [
            "php"
            "-S"
            "0.0.0.0:$PORT"
            "-t"
            "public"
          ];
          manager = "web";
        };
      };
    };
  };
}