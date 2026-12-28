// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data95.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data95 _$Data95FromJson(Map<String, dynamic> json) => Data95(
  branchId: (json['branch_id'] as num).toInt(),
  businessDay: BusinessDay.fromJson(
    json['business_day'] as Map<String, dynamic>,
  ),
  days: (json['days'] as List<dynamic>)
      .map((e) => Days3.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data95ToJson(Data95 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'business_day': instance.businessDay,
  'days': instance.days,
};
