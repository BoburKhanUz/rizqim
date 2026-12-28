// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'receipt.dart';

part 'data328.g.dart';

@JsonSerializable()
class Data328 {
  const Data328({required this.replayed, required this.receipt});

  factory Data328.fromJson(Map<String, Object?> json) =>
      _$Data328FromJson(json);

  final bool replayed;
  final Receipt receipt;

  Map<String, Object?> toJson() => _$Data328ToJson(this);
}
