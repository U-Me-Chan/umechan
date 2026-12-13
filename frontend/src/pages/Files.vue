<template>
  <div class="file-list">
    <div class="files-header">
      <h1 class="y2k-heading">Files ✦</h1>
    </div>

    <b-pagination
      :total="count"
      :current="current"
      :per-page="perPage"
      :page-input="true"
      v-model="current"
      v-on:change="changePage"
      order="is-centered"
      size="is-small"
    >
    </b-pagination>

    <div class="files">
      <File
        :name="file.name"
        :original="file.original"
        :thumbnail="file.thumbnail"
        :postIds="file.post_ids"
        v-for="file in files"
        :key="file.name"
      />
    </div>

    <b-pagination
      :total="count"
      :current="current"
      :per-page="perPage"
      :page-input="true"
      v-model="current"
      v-on:change="changePage"
      order="is-centered"
      size="is-small"
    >
    </b-pagination>
  </div>
</template>

<script>
import { bus } from '../bus'
import File from '../components/Admin/File.vue'
import { getFiles } from '../api/files'

export default {
  components: {
    File
  },
  data: function () {
    return {
      files: [],
      count: 0,
      current: 1,
      perPage: 6
    }
  },
  created: function () {
    this.init()

    bus.$on('files.file.deleted', this.onFileDeleted)
  },
  beforeDestroy: function () {
    bus.$off('files.file.deleted', this.onFileDeleted)
  },
  methods: {
    onFileDeleted: function () {
      this.getFiles(this.current)
    },
    changePage: function (page) {
      this.$router.push('/admin/files/' + page)
    },
    init: function () {
      this.getFiles(this.current)
    },
    getFiles: function (page) {
      var self = this
      bus.$emit('app.loader', [true])

      var offset = page - 1
      offset = offset * this.perPage

      getFiles({
        offset: offset,
        limit: this.perPage
      })
        .then((response) => {
          self.files = response.data.files
          self.count = response.data.count
          bus.$emit('app.loader', [false])
        })
        .catch(() => {
          bus.$emit('app.loader', [false])
        })
    }
  },
  watch: {
    $route: function (to, from) {
      if (to.path !== from.path) {
        this.init()
      }
    }
  }
}
</script>

<style scoped>
.files-header {
  text-align: center;
}

.files-header h1 {
  font-size: clamp(36px, 6vw, 56px);
  margin: 20px;
  transform: rotate(-1.5deg);
}

.files {
  display: flex;
  flex-direction: row;
  flex-wrap: wrap;
}

.theme-dark .file-list .box {
  background-color: var(--color-card-bg);
  color: var(--color-text);
}
</style>
