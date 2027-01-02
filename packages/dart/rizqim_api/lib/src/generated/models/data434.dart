// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'bill5.dart';
import 'order8.dart';

part 'data434.g.dart';

@JsonSerializable()
class Data434 {
  const Data434({required this.bill, required this.order});

  factory Data434.fromJson(Map<String, Object?> json) =>
      _$Data434FromJson(json);

  final Bill5 bill;
  final Order8 order;

  Map<String, Object?> toJson() => _$Data434ToJson(this);
}
