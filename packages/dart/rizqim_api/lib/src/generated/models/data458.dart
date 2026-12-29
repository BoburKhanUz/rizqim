// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'source.dart';
import 'target.dart';

part 'data458.g.dart';

@JsonSerializable()
class Data458 {
  const Data458({
    required this.source,
    required this.target,
    required this.itemId,
    required this.sourceClosed,
    required this.lostDiscount,
  });

  factory Data458.fromJson(Map<String, Object?> json) =>
      _$Data458FromJson(json);

  final Source source;
  final Target target;
  @JsonKey(name: 'item_id')
  final int itemId;
  @JsonKey(name: 'source_closed')
  final bool sourceClosed;
  @JsonKey(name: 'lost_discount')
  final String? lostDiscount;

  Map<String, Object?> toJson() => _$Data458ToJson(this);
}
