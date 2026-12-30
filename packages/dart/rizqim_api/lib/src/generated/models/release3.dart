// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'app_release_state.dart';

part 'release3.g.dart';

@JsonSerializable()
class Release3 {
  const Release3({
    required this.state,
    required this.latest,
    required this.url,
  });

  factory Release3.fromJson(Map<String, Object?> json) =>
      _$Release3FromJson(json);

  final AppReleaseState state;
  final String? latest;
  final String? url;

  Map<String, Object?> toJson() => _$Release3ToJson(this);
}
