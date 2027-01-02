// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'bill7.dart';

part 'data530.g.dart';

@JsonSerializable()
class Data530 {
  const Data530({required this.bill});

  factory Data530.fromJson(Map<String, Object?> json) =>
      _$Data530FromJson(json);

  final Bill7 bill;

  Map<String, Object?> toJson() => _$Data530ToJson(this);
}
