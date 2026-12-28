// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'app.g.dart';

@JsonSerializable()
class App {
  const App({
    required this.minBuild,
    required this.latestBuild,
    required this.updateUrl,
  });

  factory App.fromJson(Map<String, Object?> json) => _$AppFromJson(json);

  @JsonKey(name: 'min_build')
  final int? minBuild;
  @JsonKey(name: 'latest_build')
  final int? latestBuild;
  @JsonKey(name: 'update_url')
  final String? updateUrl;

  Map<String, Object?> toJson() => _$AppToJson(this);
}
