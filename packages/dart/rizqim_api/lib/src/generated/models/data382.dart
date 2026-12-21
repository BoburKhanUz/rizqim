// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'voucher2.dart';
import 'entries12.dart';

part 'data382.g.dart';

@JsonSerializable()
class Data382 {
  const Data382({required this.voucher, required this.entries});

  factory Data382.fromJson(Map<String, Object?> json) =>
      _$Data382FromJson(json);

  final Voucher2 voucher;
  final List<Entries12> entries;

  Map<String, Object?> toJson() => _$Data382ToJson(this);
}
