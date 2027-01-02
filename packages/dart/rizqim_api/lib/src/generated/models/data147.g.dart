// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data147.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data147 _$Data147FromJson(Map<String, dynamic> json) => Data147(
  branchId: (json['branch_id'] as num).toInt(),
  timezone: json['timezone'] as String,
  businessDayStartsAt: json['business_day_starts_at'] as String,
  posSettings: PosSettings2.fromJson(
    json['pos_settings'] as Map<String, dynamic>,
  ),
  kitchenOutput: KitchenOutput2.fromJson(
    json['kitchen_output'] as Map<String, dynamic>,
  ),
);

Map<String, dynamic> _$Data147ToJson(Data147 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'timezone': instance.timezone,
  'business_day_starts_at': instance.businessDayStartsAt,
  'pos_settings': instance.posSettings,
  'kitchen_output': instance.kitchenOutput,
};
