// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'releases.dart';

part 'data464.g.dart';

@JsonSerializable()
class Data464 {
  const Data464({required this.releases});

  factory Data464.fromJson(Map<String, Object?> json) =>
      _$Data464FromJson(json);

  final List<Releases> releases;

  Map<String, Object?> toJson() => _$Data464ToJson(this);
}
