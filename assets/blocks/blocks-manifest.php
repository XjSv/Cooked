<?php
// This file is generated. Do not modify it manually.
return array(
	'recipe' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'cooked/recipe',
		'title' => 'Recipe',
		'category' => 'cooked',
		'description' => 'Show a recipe in your post.',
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
			)
		),
		'usesContext' => array(
			'postId'
		),
		'supports' => array(
			'html' => false
		),
		'editorScript' => 'file:./index.js'
	)
);
