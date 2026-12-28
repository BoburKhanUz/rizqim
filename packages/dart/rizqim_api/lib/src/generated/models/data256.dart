// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'vouchers.dart';
import 'meta.dart';

part 'data256.g.dart';

@JsonSerializable()
class Data256 {
  const Data256({required this.vouchers, required this.meta});

  factory Data256.fromJson(Map<String, Object?> json) =>
      _$Data256FromJson(json);

  final List<Vouchers> vouchers;
  final Meta meta;

  Map<String, Object?> toJson() => _$Data256ToJson(this);
}
