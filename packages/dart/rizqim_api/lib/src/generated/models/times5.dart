// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'times5.g.dart';

@JsonSerializable()
class Times5 {
  const Times5({
    required this.assignedAt,
    required this.acceptedAt,
    required this.pickedUpAt,
    required this.arrivedAt,
    required this.completedAt,
    required this.returnedAt,
    required this.endedAt,
  });

  factory Times5.fromJson(Map<String, Object?> json) => _$Times5FromJson(json);

  @JsonKey(name: 'assigned_at')
  final String? assignedAt;
  @JsonKey(name: 'accepted_at')
  final String? acceptedAt;
  @JsonKey(name: 'picked_up_at')
  final String? pickedUpAt;
  @JsonKey(name: 'arrived_at')
  final String? arrivedAt;
  @JsonKey(name: 'completed_at')
  final String? completedAt;
  @JsonKey(name: 'returned_at')
  final String? returnedAt;
  @JsonKey(name: 'ended_at')
  final String? endedAt;

  Map<String, Object?> toJson() => _$Times5ToJson(this);
}
