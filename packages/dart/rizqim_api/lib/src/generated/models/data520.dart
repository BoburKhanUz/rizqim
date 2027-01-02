// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'releases.dart';

part 'data520.g.dart';

@JsonSerializable()
class Data520 {
  const Data520({required this.releases});

  factory Data520.fromJson(Map<String, Object?> json) =>
      _$Data520FromJson(json);

  final List<Releases> releases;

  Map<String, Object?> toJson() => _$Data520ToJson(this);
}
