// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data98.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data98 _$Data98FromJson(Map<String, dynamic> json) => Data98(
  branchId: (json['branch_id'] as num).toInt(),
  businessDay: BusinessDay.fromJson(
    json['business_day'] as Map<String, dynamic>,
  ),
  days: (json['days'] as List<dynamic>)
      .map((e) => Days3.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data98ToJson(Data98 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'business_day': instance.businessDay,
  'days': instance.days,
};
