// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'store7.g.dart';

@JsonSerializable()
class Store7 {
  const Store7({required this.id, required this.name, required this.timezone});

  factory Store7.fromJson(Map<String, Object?> json) => _$Store7FromJson(json);

  final int id;
  final String name;
  final String timezone;

  Map<String, Object?> toJson() => _$Store7ToJson(this);
}
