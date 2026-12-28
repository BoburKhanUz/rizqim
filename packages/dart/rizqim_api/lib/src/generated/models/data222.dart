// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data222.g.dart';

@JsonSerializable()
class Data222 {
  const Data222({required this.deleted});

  factory Data222.fromJson(Map<String, Object?> json) =>
      _$Data222FromJson(json);

  final bool deleted;

  Map<String, Object?> toJson() => _$Data222ToJson(this);
}
