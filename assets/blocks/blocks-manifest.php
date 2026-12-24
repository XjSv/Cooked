<?php
// This file is generated. Do not modify it manually.
return array(
	'recipe' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'cooked/recipe',
		'title' => 'Recipe',
		'category' => 'cooked',
		'description' => 'Create a recipe in your post, or show an existing one.',
		'keywords' => array(
			'cooked',
			'food',
			'cooking'
		),
		'textdomain' => 'cooked',
		'attributes' => array(
			'id' => array(
				'type' => 'number'
			),
			'layout' => array(
				'type' => 'string',
				'default' => ''
			),
			'edits' => array(
				'type' => 'object',
				'role' => 'local'
			)
		),
		'usesContext' => array(
			'postId'
		),
		'supports' => array(
			'html' => false
		),
		'editorScript' => 'file:./index.js',
		'editorStyle' => 'file:./index.css'
	)
);
