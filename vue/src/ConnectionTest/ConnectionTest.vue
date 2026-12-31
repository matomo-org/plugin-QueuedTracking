<!--
  Matomo - free/libre analytics platform

  @link    https://matomo.org
  @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
-->

<template>
  <div class="queuedTrackingConnectionTest" ref="root">
    <input
      type="button"
      class="btn btn-outline"
      :disabled="isTesting"
      :value="title"
      @click="testConnection()"
    />
    <ActivityIndicator :loading="isTesting" />
    <Alert
      v-if="message"
      style="margin-top: 16px"
      :severity="isSuccess ? 'success' : 'danger'"
    >
      {{ message }}
    </Alert>
  </div>
</template>

<script lang="ts">
import { defineComponent } from 'vue';
import { ActivityIndicator, AjaxHelper, Alert } from 'CoreHome';

interface ConnectionTestState {
  isTesting: boolean;
  isSuccess: boolean;
  message: string;
}

export default defineComponent({
  props: {
    title: String,
    uiControlAttributes: Object,
  },
  inheritAttrs: false,
  components: {
    ActivityIndicator,
    Alert,
  },
  data(): ConnectionTestState {
    return {
      isTesting: false,
      isSuccess: false,
      message: '',
    };
  },
  methods: {
    // a custom field only gets its own value, so the unsaved values of the other fields are read
    // from the form
    getFormValues() {
      const form = (this.$refs.root as HTMLElement).closest('.card-content');
      const names = (this.uiControlAttributes?.settings || []) as string[];
      const values: { name: string, value: string }[] = [];

      names.forEach((name) => {
        const inputs = Array.from(
          form?.querySelectorAll<HTMLInputElement>(`input[name="${name}"]`) || [],
        );

        if (inputs[0]?.type === 'checkbox') {
          values.push({ name, value: inputs[0].checked ? '1' : '0' });
          return;
        }

        const input = inputs.find((i) => i.type !== 'radio' || i.checked);
        if (input) {
          values.push({ name, value: input.value });
        }
      });

      return values;
    },
    testConnection() {
      this.isTesting = true;
      this.message = '';

      AjaxHelper.post<{ value: string }>(
        { method: 'QueuedTracking.testConnection' },
        { settingValues: { QueuedTracking: this.getFormValues() } },
        { createErrorNotification: false },
      ).then((response) => {
        this.isSuccess = true;
        this.message = response.value;
      }).catch((error) => {
        this.isSuccess = false;
        this.message = error.message || error;
      }).finally(() => {
        this.isTesting = false;
      });
    },
  },
});
</script>
