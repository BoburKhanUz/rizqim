// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'story_reason_kind.dart';
import 'story_channel.dart';
import 'menu_unit.dart';

part 'reasons.g.dart';

@JsonSerializable()
class Reasons {
  const Reasons({
    required this.kind,
    required this.amount,
    required this.name,
    required this.branch,
    required this.channel,
    required this.at,
    required this.quantity,
    required this.baseQuantity,
    required this.unit,
    required this.count,
    required this.baseCount,
    required this.price,
    required this.basePrice,
  });

  factory Reasons.fromJson(Map<String, Object?> json) =>
      _$ReasonsFromJson(json);

  final StoryReasonKind kind;
  final String amount;
  final String? name;
  final String? branch;
  final StoryChannel? channel;
  final String? at;
  final String? quantity;
  @JsonKey(name: 'base_quantity')
  final String? baseQuantity;
  final MenuUnit? unit;
  final int? count;
  @JsonKey(name: 'base_count')
  final int? baseCount;
  final String? price;
  @JsonKey(name: 'base_price')
  final String? basePrice;

  Map<String, Object?> toJson() => _$ReasonsToJson(this);
}
