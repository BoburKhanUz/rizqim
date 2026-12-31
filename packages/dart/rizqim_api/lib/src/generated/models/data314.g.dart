// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data314.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data314 _$Data314FromJson(Map<String, dynamic> json) => Data314(
  branchId: (json['branch_id'] as num).toInt(),
  weekendDays: (json['weekend_days'] as List<dynamic>)
      .map((e) => (e as num).toInt())
      .toList(),
  holidays: (json['holidays'] as List<dynamic>)
      .map((e) => e as String)
      .toList(),
);

Map<String, dynamic> _$Data314ToJson(Data314 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'weekend_days': instance.weekendDays,
  'holidays': instance.holidays,
};
