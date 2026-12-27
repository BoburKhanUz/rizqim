// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'receipt.dart';

part 'data313.g.dart';

@JsonSerializable()
class Data313 {
  const Data313({required this.replayed, required this.receipt});

  factory Data313.fromJson(Map<String, Object?> json) =>
      _$Data313FromJson(json);

  final bool replayed;
  final Receipt receipt;

  Map<String, Object?> toJson() => _$Data313ToJson(this);
}
