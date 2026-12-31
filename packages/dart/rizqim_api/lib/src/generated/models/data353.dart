// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'receipt3.dart';

part 'data353.g.dart';

@JsonSerializable()
class Data353 {
  const Data353({required this.already, required this.receipt});

  factory Data353.fromJson(Map<String, Object?> json) =>
      _$Data353FromJson(json);

  final bool already;
  final Receipt3 receipt;

  Map<String, Object?> toJson() => _$Data353ToJson(this);
}
