// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'source.dart';
import 'target.dart';
import 'lost_waived.dart';

part 'data467.g.dart';

@JsonSerializable()
class Data467 {
  const Data467({
    required this.source,
    required this.target,
    required this.itemId,
    required this.sourceClosed,
    required this.lostDiscount,
    required this.lostWaived,
  });

  factory Data467.fromJson(Map<String, Object?> json) =>
      _$Data467FromJson(json);

  final Source source;
  final Target target;
  @JsonKey(name: 'item_id')
  final int itemId;
  @JsonKey(name: 'source_closed')
  final bool sourceClosed;
  @JsonKey(name: 'lost_discount')
  final String? lostDiscount;
  @JsonKey(name: 'lost_waived')
  final List<LostWaived> lostWaived;

  Map<String, Object?> toJson() => _$Data467ToJson(this);
}
