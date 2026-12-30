// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'courier14.dart';

part 'outstanding2.g.dart';

@JsonSerializable()
class Outstanding2 {
  const Outstanding2({required this.courier, required this.balance});

  factory Outstanding2.fromJson(Map<String, Object?> json) =>
      _$Outstanding2FromJson(json);

  final Courier14 courier;
  final String balance;

  Map<String, Object?> toJson() => _$Outstanding2ToJson(this);
}
