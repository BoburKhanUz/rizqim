// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data146.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data146 _$Data146FromJson(Map<String, dynamic> json) => Data146(
  branchId: (json['branch_id'] as num).toInt(),
  timezone: json['timezone'] as String,
  businessDayStartsAt: json['business_day_starts_at'] as String,
  posSettings: PosSettings.fromJson(
    json['pos_settings'] as Map<String, dynamic>,
  ),
  kitchenOutput: KitchenOutput.fromJson(
    json['kitchen_output'] as Map<String, dynamic>,
  ),
);

Map<String, dynamic> _$Data146ToJson(Data146 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'timezone': instance.timezone,
  'business_day_starts_at': instance.businessDayStartsAt,
  'pos_settings': instance.posSettings,
  'kitchen_output': instance.kitchenOutput,
};
