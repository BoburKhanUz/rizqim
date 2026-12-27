// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'app_release_state.dart';

part 'release2.g.dart';

@JsonSerializable()
class Release2 {
  const Release2({
    required this.state,
    required this.latest,
    required this.url,
  });

  factory Release2.fromJson(Map<String, Object?> json) =>
      _$Release2FromJson(json);

  final AppReleaseState state;
  final String? latest;
  final String? url;

  Map<String, Object?> toJson() => _$Release2ToJson(this);
}
