# AI Context

## INTRODUCTION

The AI Context module provides site-specific AI context entities and dynamic
routing for sub-agents. This module allows you to create, manage, and organize
contextual information that can be intelligently selected and provided to
AI agents based on the current task or user prompt. It enables AI systems to
access relevant site-specific knowledge and information to improve their
responses and decision-making.

## REQUIREMENTS

This module relies on the following dependencies:
- AI (Artificial Intelligence) module - Core AI functionality
- AI Agents module - Agent management system
- Taxonomy module - For organizing context items with tags

## INSTALLATION

Install as you would normally install a contributed Drupal module.

After enabling the module:

1. Create one or more AI Agents (required for agent-side configuration):
   - Go to `/admin/config/ai/agents` and add an AI Agent.
2. Create context items:
   - Go to `/admin/ai/context/items` and add AI Context Items.
3. Configure agent context pools:
   - Go to `/admin/ai/context/settings/agents` and assign context items to each
     agent.

## FEATURES

- **Context Management**: Create and manage AI context item entities with markdown
content
- **Tag-based Organization**: Organize context items using taxonomy tags for better
categorization
- **Intelligent Selection**: Automatically select relevant context items based on
task descriptions
- **Agent Pools**: Configure specific context pools for different AI agents
- **Function Calling**: Provides AI function calls for retrieving relevant
context
- **Configurable Strategy**: Choose from different context selection strategies
(keyword-based or LLM-assisted)
- **Administrative Interface**: Full CRUD operations through Drupal's admin
interface

## CONFIGURATION

After installation, configure the module at:
- Settings: `/admin/ai/context/settings` (redirects to General Settings)
  - General Settings: `/admin/ai/context/settings/general`
  - Context Items: `/admin/ai/context/settings/items`
  - Agent Context: `/admin/ai/context/settings/agents`
- Manage context items: `/admin/ai/context/items`
- Default settings include:
  - Strategy: keyword
  - Max context items: 3
  - Max tokens: 1200

## PERMISSIONS

The module provides the following permission:
- **Administer AI Context**: Manage AI Context entities, settings, and pools
(restricted access)
