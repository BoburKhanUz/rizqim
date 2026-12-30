// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'releases.dart';

part 'data504.g.dart';

@JsonSerializable()
class Data504 {
  const Data504({required this.releases});

  factory Data504.fromJson(Map<String, Object?> json) =>
      _$Data504FromJson(json);

  final List<Releases> releases;

  Map<String, Object?> toJson() => _$Data504ToJson(this);
}
