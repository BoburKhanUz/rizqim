// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'unpaid_expired.g.dart';

@JsonSerializable()
class UnpaidExpired {
  const UnpaidExpired({required this.count, required this.lostRevenue});

  factory UnpaidExpired.fromJson(Map<String, Object?> json) =>
      _$UnpaidExpiredFromJson(json);

  final int count;
  @JsonKey(name: 'lost_revenue')
  final String lostRevenue;

  Map<String, Object?> toJson() => _$UnpaidExpiredToJson(this);
}
