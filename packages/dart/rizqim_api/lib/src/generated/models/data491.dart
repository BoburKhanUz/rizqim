// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'releases.dart';

part 'data491.g.dart';

@JsonSerializable()
class Data491 {
  const Data491({required this.releases});

  factory Data491.fromJson(Map<String, Object?> json) =>
      _$Data491FromJson(json);

  final List<Releases> releases;

  Map<String, Object?> toJson() => _$Data491ToJson(this);
}
