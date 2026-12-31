// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'bill7.dart';

part 'data511.g.dart';

@JsonSerializable()
class Data511 {
  const Data511({required this.bill});

  factory Data511.fromJson(Map<String, Object?> json) =>
      _$Data511FromJson(json);

  final Bill7 bill;

  Map<String, Object?> toJson() => _$Data511ToJson(this);
}
