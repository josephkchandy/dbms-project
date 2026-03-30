<?php
include("main.php");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dodge the Blocks</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { text-align: center; font-family: Arial, sans-serif; background-color: #222; color: white; }
        h1 { margin-top: 20px; }
        #game-container {
            position: relative;
            width: 400px;
            height: 500px;
            background-color: black;
            border: 2px solid white;
            margin: auto;
            overflow: hidden;
        }
        .player {
            width: 40px;
            height: 40px;
            background-color: blue;
            position: absolute;
            bottom: 10px;
            left: 50%;
            transform: translateX(-50%);
        }
        .block {
            width: 40px;
            height: 40px;
            background-color: red;
            position: absolute;
            top: -50px;
        }
