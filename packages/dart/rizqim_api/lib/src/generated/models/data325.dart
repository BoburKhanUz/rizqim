// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'receipt.dart';

part 'data325.g.dart';

@JsonSerializable()
class Data325 {
  const Data325({required this.replayed, required this.receipt});

  factory Data325.fromJson(Map<String, Object?> json) =>
      _$Data325FromJson(json);

  final bool replayed;
  final Receipt receipt;

  Map<String, Object?> toJson() => _$Data325ToJson(this);
}
