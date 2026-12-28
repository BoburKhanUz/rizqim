// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'writeoff.dart';

part 'data336.g.dart';

@JsonSerializable()
class Data336 {
  const Data336({required this.replayed, required this.writeoff});

  factory Data336.fromJson(Map<String, Object?> json) =>
      _$Data336FromJson(json);

  final bool replayed;
  final Writeoff writeoff;

  Map<String, Object?> toJson() => _$Data336ToJson(this);
}
