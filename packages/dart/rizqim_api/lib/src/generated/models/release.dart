// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'state.dart';

part 'release.g.dart';

@JsonSerializable()
class Release {
  const Release({
    required this.state,
    required this.minVersion,
    required this.latest,
    required this.url,
  });

  factory Release.fromJson(Map<String, Object?> json) =>
      _$ReleaseFromJson(json);

  final State state;
  @JsonKey(name: 'min_version')
  final String minVersion;
  final String latest;
  final String url;

  Map<String, Object?> toJson() => _$ReleaseToJson(this);
}
