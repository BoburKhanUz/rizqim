// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'voucher2.dart';
import 'entries12.dart';

part 'data426.g.dart';

@JsonSerializable()
class Data426 {
  const Data426({required this.voucher, required this.entries});

  factory Data426.fromJson(Map<String, Object?> json) =>
      _$Data426FromJson(json);

  final Voucher2 voucher;
  final List<Entries12> entries;

  Map<String, Object?> toJson() => _$Data426ToJson(this);
}
