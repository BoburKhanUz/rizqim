// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'releases.dart';

part 'data519.g.dart';

@JsonSerializable()
class Data519 {
  const Data519({required this.releases});

  factory Data519.fromJson(Map<String, Object?> json) =>
      _$Data519FromJson(json);

  final List<Releases> releases;

  Map<String, Object?> toJson() => _$Data519ToJson(this);
}
