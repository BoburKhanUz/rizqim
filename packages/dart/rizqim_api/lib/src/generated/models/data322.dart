// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'writeoff.dart';

part 'data322.g.dart';

@JsonSerializable()
class Data322 {
  const Data322({required this.replayed, required this.writeoff});

  factory Data322.fromJson(Map<String, Object?> json) =>
      _$Data322FromJson(json);

  final bool replayed;
  final Writeoff writeoff;

  Map<String, Object?> toJson() => _$Data322ToJson(this);
}
