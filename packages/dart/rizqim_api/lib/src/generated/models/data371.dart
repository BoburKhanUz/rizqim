// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'writeoff2.dart';

part 'data371.g.dart';

@JsonSerializable()
class Data371 {
  const Data371({required this.already, required this.writeoff});

  factory Data371.fromJson(Map<String, Object?> json) =>
      _$Data371FromJson(json);

  final bool already;
  final Writeoff2 writeoff;

  Map<String, Object?> toJson() => _$Data371ToJson(this);
}
