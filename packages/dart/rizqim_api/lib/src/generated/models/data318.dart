// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'receipt2.dart';

part 'data318.g.dart';

@JsonSerializable()
class Data318 {
  const Data318({required this.already, required this.receipt});

  factory Data318.fromJson(Map<String, Object?> json) =>
      _$Data318FromJson(json);

  final bool already;
  final Receipt2 receipt;

  Map<String, Object?> toJson() => _$Data318ToJson(this);
}
