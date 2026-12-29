// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'voucher2.dart';
import 'entries14.dart';

part 'data508.g.dart';

@JsonSerializable()
class Data508 {
  const Data508({required this.voucher, required this.entries});

  factory Data508.fromJson(Map<String, Object?> json) =>
      _$Data508FromJson(json);

  final Voucher2 voucher;
  final List<Entries14> entries;

  Map<String, Object?> toJson() => _$Data508ToJson(this);
}
